<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\TestCase;

enum DebugCoverageEnum { case Ready; }

final class DebugCoverageObject
{
    public string $public = '<public>';
    protected int $protected = 2;
    private bool $private = false;
    public string $uninitialized;
}

final class DebugOutputCoverageTest extends TestCase
{
    private bool $cli;
    private array $state;

    protected function setUp(): void
    {
        $this->cli = \Fuel::$is_cli;
        foreach (['js_displayed', 'files', 'max_nesting_level', 'js_toggle_open'] as $name) {
            $this->state[$name] = (new \ReflectionProperty(\Debug::class, $name))->getValue();
        }
        (new \ReflectionProperty(\Debug::class, 'js_displayed'))->setValue(null, false);
    }

    protected function tearDown(): void
    {
        \Fuel::$is_cli = $this->cli;
        foreach ($this->state as $name => $value) {
            (new \ReflectionProperty(\Debug::class, $name))->setValue(null, $value);
        }
    }

    public static function values(): iterable
    {
        yield ['<string>', '(String)', '&lt;string&gt;'];
        yield [1.25, '(Float)', '1.25'];
        yield [42, '(Integer)', '42'];
        yield [null, ': null', ': null'];
        yield [true, '(Boolean)', 'true'];
        yield [false, '(Boolean)', 'false'];
        yield [[], '(Array, 0 elements)', '(Array, 0 elements)'];
        yield [['item' => 'value'], '(Array, 1 element)', 'value'];
        yield [DebugCoverageEnum::Ready, '(Enum)', 'Ready'];
    }

    #[DataProvider('values')]
    public function testFormattedValuesExposeTypeAndEscapeStrings(mixed $value, string $type, string $expected): void
    {
        $output = \Debug::format('<name>', $value);
        self::assertStringContainsString('&lt;name&gt;', $output);
        self::assertStringContainsString($type, $output);
        self::assertStringContainsString($expected, $output);
    }

    public function testObjectsExposeVisibilityAndUninitializedProperties(): void
    {
        $output = \Debug::format('object', new DebugCoverageObject());
        foreach (['private', 'protected', 'public', '*uninitialized*', '&lt;public&gt;'] as $expected) {
            self::assertStringContainsString($expected, $output);
        }
        self::assertStringContainsString('(Object #', \Debug::format('empty', new \stdClass()));
        self::assertStringContainsString('null</i>', \Debug::format(null, 1, 1));
        self::assertStringContainsString('empty</i>', \Debug::format('', 1, 1));
        $resource = fopen('php://memory', 'w+');
        try { self::assertStringContainsString('Resource id #', \Debug::format('resource', $resource)); }
        finally { fclose($resource); }
        \Debug::$max_nesting_level = 0;
        self::assertStringContainsString('...', \Debug::format('nested', ['child' => [1]]));
        self::assertStringContainsString('...', \Debug::format('nested', new DebugCoverageObject()));
    }

    public function testCliAndHtmlOutputUseTheirRespectivePresentations(): void
    {
        \Fuel::$is_cli = true;
        self::assertStringContainsString('string(5) "value"', $this->capture(static fn () => \Debug::dump('value')));
        \Fuel::$is_cli = false;
        \Debug::$js_toggle_open = true;
        $first = $this->capture(static fn () => \Debug::dump(['<input>']));
        self::assertStringContainsString('fuel_debug_toggle', $first);
        self::assertStringContainsString('&lt;input&gt;', $first);
        self::assertStringNotContainsString('<script', $this->capture(static fn () => \Debug::dump('again')));
        (new \ReflectionProperty(\Debug::class, 'js_displayed'))->setValue(null, false);
        self::assertStringContainsString('fuelphp-inspect', $this->capture(static fn () => \Debug::inspect('value')));
        self::assertStringNotContainsString('<script', $this->capture(static fn () => \Debug::inspect('again')));
    }

    public function testFileSnippetsSupportHighlightingCachingAndSyntheticFrames(): void
    {
        $path = FUEL_TEST_TMP.'debug-lines.php';
        file_put_contents($path, "<?php\n\$value = 1;\necho \$value;\n");
        self::assertSame([1 => '<?php', 2 => '$value = 1;', 3 => 'echo $value;'], \Debug::file_lines($path, 2, false, 1));
        self::assertStringContainsString('span', implode('', \Debug::file_lines($path, 1, true, 5)));
        self::assertSame('', \Debug::file_lines("test: eval()'d code", 1));
        self::assertSame('', \Debug::file_lines('runtime-created function', 1));
    }

    public function testBacktraceContainsCallSitesAndInternalFrames(): void
    {
        \Fuel::$is_cli = true;
        $trace = [['file' => '/tmp/example.php', 'line' => 12, 'class' => 'Example', 'function' => 'run'], ['function' => 'internal'], []];
        $output = \Debug::backtrace($trace);
        self::assertStringContainsString('/tmp/example.php:12', $output);
        self::assertStringContainsString('Example::run()', $output);
        self::assertStringContainsString('[internal function]', $output);
        self::assertStringContainsString('Debug::backtrace()', \Debug::backtrace());
        \Fuel::$is_cli = false;
        self::assertStringContainsString('fuelphp-dump', $this->capture(static fn () => \Debug::backtrace($trace)));
    }

    public function testEnvironmentInventoryMethodsExposeRealRuntimeInformation(): void
    {
        \Fuel::$is_cli = true;
        foreach (['classes' => 'DebugOutputCoverageTest', 'interfaces' => 'Stringable', 'includes' => 'DebugOutputCoverageTest.php', 'functions' => 'strlen', 'constants' => 'PHP_VERSION', 'extensions' => 'Core'] as $method => $expected) {
            self::assertStringContainsString($expected, $this->capture(static fn () => \Debug::$method()));
        }
        self::assertNotSame('', $this->capture(static fn () => \Debug::headers()));
    }

    public function testBenchmarkReportsCallbackResultsAndRuntimeMeasurements(): void
    {
        $result = \Debug::benchmark(static fn ($left, $right) => $left + $right, [3, 5]);
        self::assertSame(8, $result['result']);
        self::assertIsNumeric($result['user']);
        self::assertIsNumeric($result['system']);
        self::assertNull(\Debug::benchmark('missing-coverage-function')['result']);
        if (is_readable(get_cfg_var('cfg_file_path') ?: '')) {
            self::assertNotEmpty($this->capture(static fn () => \Debug::phpini()));
        } else { self::assertFalse(\Debug::phpini()); }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testOptionalRuntimeFallbacksAndInternalDiagnosticFrames(): void
    {
        require __DIR__.'/fixtures/debug-runtime-boundaries.php';
        $result = \Debug::benchmark(static fn () => 'measured');
        self::assertSame('measured', $result['result']);
        self::assertIsNumeric($result['user']);
        self::assertSame('0.000000', $result['system']);
        self::assertFalse(\Debug::phpini());
        \Fuel::$is_cli = false;
        self::assertStringContainsString('DebugOutputCoverageTest.php', $this->capture(static fn () => \Debug::dump('internal caller')));
        self::assertStringContainsString('DebugOutputCoverageTest.php', $this->capture(static fn () => \Debug::inspect('internal caller')));
    }

    private function capture(callable $operation): string
    {
        ob_start();
        try { $operation(); return ob_get_contents(); }
        finally { ob_end_clean(); }
    }
}

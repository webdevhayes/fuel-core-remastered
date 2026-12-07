<?php
namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

final class ViewCoverageProbe extends \View
{
    public function dataFor(string $scope): array { return $this->get_data($scope); }
}

final class ViewCoverageSanitized implements \Sanitization
{
    private bool $clean = false;
    public function sanitize() { $this->clean = true; return $this; }
    public function unsanitize() { $this->clean = false; return $this; }
    public function sanitized() { return $this->clean; }
    public function __toString(): string { return $this->clean ? '&lt;item&gt;' : '<item>'; }
}

final class ViewCoverageHandledException extends \RuntimeException
{
    public static bool $handled = false;
    public function handle() { self::$handled = true; }
}

final class ViewLifecycleCoverageTest extends TestCase
{
    private array $globals;
    private array $filters;
    private mixed $language;
    private mixed $closures;
    protected function setUp(): void
    {
        $this->globals = (new \ReflectionProperty(\View::class, 'global_data'))->getValue();
        $this->filters = (new \ReflectionProperty(\View::class, 'global_filter'))->getValue();
        (new \ReflectionProperty(\View::class, 'global_data'))->setValue(null, []);
        (new \ReflectionProperty(\View::class, 'global_filter'))->setValue(null, []);
        $this->language = \Config::get('language');
        $this->closures = \Config::get('filter_closures', true);
    }
    protected function tearDown(): void
    {
        (new \ReflectionProperty(\View::class, 'global_data'))->setValue(null, $this->globals);
        (new \ReflectionProperty(\View::class, 'global_filter'))->setValue(null, $this->filters);
        \Config::set('language', $this->language);
        \Config::set('filter_closures', $this->closures);
        \Request::active(null);
    }
    private function fixture(string $contents, string $extension = 'php'): string
    {
        $file = FUEL_TEST_TMP.'view-'.bin2hex(random_bytes(4)).'.'.$extension;
        file_put_contents($file, $contents);
        return $file;
    }
    public function testLocalDataOverridesGlobalsAndFiltersRespectExplicitRules(): void
    {
        \View::set_global(['shared' => '<global>', 'global' => '<g>'], null, true);
        \View::set_global('plain', '<plain>', false);
        $view = new ViewCoverageProbe(null, ['shared' => '<local>', 'nested' => ['name' => '<n>']], true);
        $view->set_safe('safe', '<safe>')->set(['extra' => '<extra>'], null, true);
        $view->set('nested.other', 'second');
        self::assertSame('<n>', $view->get('nested.name'));
        self::assertSame('second', $view->get('nested.other'));
        self::assertSame('&lt;local&gt;', $view->dataFor('all')['shared']);
        self::assertSame('<safe>', $view->dataFor('local')['safe']);
        self::assertSame('&lt;extra&gt;', $view->dataFor('local')['extra']);
        self::assertSame(['shared' => '&lt;global&gt;', 'global' => '&lt;g&gt;', 'plain' => '<plain>'], $view->dataFor('global'));
        self::assertSame([], $view->dataFor('unknown'));
        self::assertSame('<g>', $view->get('global'));
        self::assertSame('fallback', $view->get('missing', static fn () => 'fallback'));
        self::assertSame('fallback', $view->get('missing.child', 'fallback'));
    }
    public function testReferencesMagicPropertiesAndSharedViewDataRemainLive(): void
    {
        $value = 'before';
        \View::bind_global('global', $value, false);
        $view = \View::forge(null, (object) ['name' => 'original'], false);
        $view->bind('bound', $value, false);
        $copy = new \View(null, $view);
        $copy->name = 'changed';
        $value = 'after';
        self::assertSame('changed', $view->name);
        self::assertSame('after', $view->bound);
        self::assertSame('after', $copy->global);
        self::assertTrue(isset($view->name));
        self::assertTrue(isset($view->global));
        unset($copy->global, $copy->name);
        self::assertFalse(isset($view->global));
        self::assertFalse(isset($view->name));
        self::assertSame(['bound' => 'after'], $view->get());
        self::assertFalse($copy->auto_filter());
        self::assertSame($copy, $copy->auto_filter(true));
        self::assertTrue($copy->auto_filter());
        $this->expectException(\OutOfBoundsException::class);
        $view->get('unknown');
    }
    public function testInvalidScalarDataIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new \View(null, 'not data');
    }
    public function testRenderingRestoresLanguageAndUnsanitizesNestedObjects(): void
    {
        $item = new ViewCoverageSanitized();
        $array = new \ArrayObject(['item' => $item]);
        \Config::set('language', 'fr');
        $view = new \View($this->fixture('<?php echo Config::get("language"), ":", $title, ":", $items["item"];'), ['title' => '<title>', 'items' => $array]);
        \Config::set('language', 'en');
        self::assertSame('fr:&lt;title&gt;:&lt;item&gt;', $view->render());
        self::assertSame('en', \Config::get('language'));
        self::assertFalse($item->sanitized());
        self::assertSame('replacement', $view->render($this->fixture('replacement')));
        self::assertSame('replacement', (string) $view);
    }
    public function testClosuresAreEvaluatedOnlyWhenConfigured(): void
    {
        \Config::set('filter_closures', true);
        $closure = static fn () => '<closure>';
        $view = new ViewCoverageProbe(null, ['value' => $closure]);
        self::assertSame('&lt;closure&gt;', $view->dataFor('local')['value']);
        \Config::set('filter_closures', false);
        $view = new ViewCoverageProbe(null, ['value' => $closure], false);
        self::assertSame($closure, $view->dataFor('local')['value']);
    }
    public function testExplicitExtensionsAndReverseSearchFindTheView(): void
    {
        $file = $this->fixture('extension', 'txt');
        $view = new \View();
        self::assertSame($view, $view->set_filename($file, true));
        self::assertSame('extension', $view->render());
        self::assertSame('extension', (new \View($file))->render());
    }
    public function testTemplateExceptionClosesOnlyItsOwnBuffer(): void
    {
        $view = new \View($this->fixture('<?php echo "discard"; throw new RuntimeException("template failure");'));
        $level = ob_get_level();
        try { $view->render(); self::fail('Template exception must propagate'); }
        catch (\RuntimeException $e) { self::assertSame('template failure', $e->getMessage()); }
        self::assertSame($level, ob_get_level());
    }
    public function testRenderingRequiresAFilename(): void
    {
        $this->expectException(\FuelException::class);
        (new \View())->render();
    }
    public function testMissingViewIsRejected(): void
    {
        $this->expectException(\FuelException::class);
        new \View('does-not-exist-coverage');
    }
    public function testStringConversionDelegatesTemplateErrorsToTheErrorHandler(): void
    {
        ViewCoverageHandledException::$handled = false;
        $view = new \View($this->fixture('<?php throw new \\Fuel\\Core\\Tests\\Remaster\\ViewCoverageHandledException("handled");'));
        self::assertSame('', (string) $view);
        self::assertTrue(ViewCoverageHandledException::$handled);
    }
    public function testRenderingUsesItsOriginalRequestAndRestoresTheCurrentRequest(): void
    {
        \Request::reset_request(true);
        $main = \Request::forge('view-main', false);
        $nested = \Request::forge('view-nested', false);
        \Request::active($nested);
        $view = new \View($this->fixture('<?php echo Request::active()->uri->get();'));
        \Request::active($main);
        self::assertSame('view-nested', $view->render());
        self::assertSame($main, \Request::active());
        \Request::active(null);
        \Request::reset_request(true);
    }}

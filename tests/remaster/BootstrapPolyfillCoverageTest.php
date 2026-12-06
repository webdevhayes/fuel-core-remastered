<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;

final class BootstrapPolyfillCoverageTest extends TestCase
{
    public function testSharedAutoloaderRegistrationCanBeRepeated(): void
    {
        $classes = (new \ReflectionProperty(\Autoloader::class, 'classes'))->getValue();
        try {
            \setup_autoloader();
            self::assertSame(COREPATH.'classes/', \Autoloader::namespace_path('Fuel\\Core'));
            self::assertSame('Fuel\\Core\\Arr', (new \ReflectionClass(\Arr::class))->getName());
            self::assertSame('fixture application', \Remaster_Fixture::application_value());
        } finally { (new \ReflectionProperty(\Autoloader::class, 'classes'))->setValue(null, $classes); }
    }

    public function testComposerLoaderIsCachedAcrossCalls(): void
    {
        $loader = \get_composer();
        self::assertInstanceOf(\Composer\Autoload\ClassLoader::class, $loader);
        self::assertSame($loader, \get_composer());
    }

    public function testPolyfillsWorkWhenNativeFunctionsAreDisabled(): void
    {
        $coverage = FUEL_TEST_TMP.'polyfill-coverage-'.bin2hex(random_bytes(6));
        $active = CodeCoverage::instance()->isActive();
        $process = proc_open([PHP_BINARY, '-d', 'pcov.enabled=0', '-d', 'display_errors=stderr',
            '-d', 'disable_functions=array_key_first,array_key_last,json_validate,hash_pbkdf2',
            __DIR__.'/fixtures/polyfill-coverage.php', COREPATH, $coverage, $active ? 'coverage' : 'plain'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);
        self::assertSame('', $errors, 'Polyfills must not emit PHP warnings or deprecations.');
        $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['first_key' => 'first', 'last_key' => 'last', 'empty_first_key' => null,
            'empty_last_key' => null, 'first' => 1, 'last' => 2, 'empty_first' => null,
            'empty_last' => null, 'valid_json' => true, 'invalid_json' => false,
            'nonstring_json' => false, 'hash' => hash_pbkdf2('sha256', 'password', 'salt', 2, 32),
            'raw_hash' => bin2hex(hash_pbkdf2('sha256', 'password', 'salt', 2, 32, true))], $result);
        if ($active) {
            try {
                // Import only the child's actual Xdebug data; the existing
                // PHPUnit source filter and executable-line analysis still apply.
                $raw = unserialize(file_get_contents($coverage), ['allowed_classes' => false]);
                self::assertIsArray($raw);
                CodeCoverage::instance()->codeCoverage()->append(RawCodeCoverageData::fromLineCoverage($raw), self::class.'::'.__FUNCTION__);
            } finally {
                unlink($coverage);
            }
        }
    }
}

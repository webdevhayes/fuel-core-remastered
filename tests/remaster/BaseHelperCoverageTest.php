<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

function baseCoverageArguments(...$arguments): array { return $arguments; }
class BaseCoverageCallable
{
    public function collect(...$arguments): array { return $arguments; }
    public static function collectStatic(...$arguments): array { return $arguments; }
    public function __invoke(...$arguments): array { return $arguments; }
}

final class BaseHelperCoverageTest extends TestCase
{
    public function testOptimizedCallbacksPreserveArgumentsForEveryDispatchForm(): void
    {
        $object = new BaseCoverageCallable();
        $callbacks = [[$object, 'collect'], [BaseCoverageCallable::class, 'collectStatic'],
            BaseCoverageCallable::class.'::collectStatic', __NAMESPACE__.'\\baseCoverageArguments',
            static fn (...$arguments) => $arguments, $object];
        foreach ($callbacks as $callback) {
            foreach (range(0, 5) as $count) {
                $arguments = array_slice(['first', 2, false, null, ['last']], 0, $count);
                self::assertSame($arguments, \call_fuel_func_array($callback, $arguments));
            }
        }
        self::assertSame(['first', 'second'], \call_fuel_func_array([$object, 'collect'], ['a' => 'first', 'b' => 'second']));
        self::assertFalse(\import('missing-coverage-library-'.bin2hex(random_bytes(5))));
        self::assertSame('http://example.test/child', \http_build_url(['host' => 'example.test'], ['path' => '/child'], HTTP_URL_JOIN_PATH));
    }

    public function testHtmlHelpersPreserveBooleanAndEscapedAttributes(): void
    {
        self::assertSame('selected="selected" checked="checked" title="a&quot;b"', \array_to_attr(['selected', 'checked' => true, 'title' => 'a"b', 'omit' => false, 'empty' => null]));
        self::assertSame('<input checked="checked" />', \html_tag('input', ['checked' => true]));
        self::assertSame('<section class="sample">body</section>', \html_tag('section', 'class="sample"', 'body'));
        self::assertSame('<section></section>', \html_tag('section'));
        self::assertTrue(\in_arrayi('VALUE', ['value']));
        self::assertFalse(\in_arrayi('other', ['value']));
        self::assertSame('&lt;tag&gt;', \e('<tag>'));
        self::assertSame('Fuel\\Core\\Arr', \get_real_class('Arr'));
        self::assertSame('Fuel\\Core\\Arr', \get_real_class('Arr'));
    }

    public function testViewAndTranslationHelpersUseRealFrameworkServices(): void
    {
        $path = FUEL_TEST_TMP.'helper-view.php';
        file_put_contents($path, '<?php echo $message;');
        self::assertSame('rendered', \render($path, ['message' => 'rendered'], false));
        $language = (new \ReflectionProperty(\Lang::class, 'lines'))->getValue();
        try {
            \Lang::set('coverage.helper', 'Hello :name');
            self::assertSame('Hello Ada', \__('coverage.helper', ['name' => 'Ada']));
        } finally { (new \ReflectionProperty(\Lang::class, 'lines'))->setValue(null, $language); }
        self::assertFalse(\logger('debug', 'coverage helper'));
    }

    public function testUrlCompositionReplacesJoinsAndStripsParts(): void
    {
        $url = 'https://user:pass@example.test:8443/base/index?old=1#anchor';
        $parts = false;
        self::assertSame('http://other.test/replaced?new=2#new', \http_build_url($url,
            ['scheme' => 'http', 'host' => 'other.test', 'path' => '/replaced', 'query' => 'new=2', 'fragment' => 'new'], HTTP_URL_REPLACE | HTTP_URL_STRIP_AUTH | HTTP_URL_STRIP_PORT, $parts));
        self::assertSame('other.test', $parts['host']);
        self::assertSame('https://user:pass@example.test:8443/base/child?old=1&new=2#anchor', \http_build_url($url,
            ['path' => 'child', 'query' => 'new=2'], HTTP_URL_JOIN_PATH | HTTP_URL_JOIN_QUERY));
        self::assertSame('https://example.test', \http_build_url($url, [], HTTP_URL_STRIP_ALL));
        self::assertSame('https://example.test:8443/base/index?old=1#anchor', \http_build_url($url, [], HTTP_URL_STRIP_AUTH));
        self::assertSame('http://example.test/relative?new=2', \http_build_url(['host' => 'example.test', 'path' => 'relative'], ['query' => 'new=2'], HTTP_URL_JOIN_QUERY));
        self::assertSame('http://example.test', \http_build_url(['host' => 'example.test']));
        self::assertSame('http://user@example.test', \http_build_url(['host' => 'example.test', 'user' => 'user']));
    }

    public function testPathAndUuidHelpersHaveDeterministicResults(): void
    {
        self::assertSame('/one/', \get_common_path(['/one/two/file', '/one/three/file']));
        self::assertSame('/one/two/', \get_common_path(['/one/two/file', '/one/two/other']));
        self::assertSame('/', \get_common_path([]));
        $path = \tempdir();
        try { self::assertDirectoryExists($path); }
        finally { rmdir($path); }
        self::assertSame(DIRECTORY_SEPARATOR === '\\', \is_windows());
        self::assertTrue(\is_uuid('550e8400-e29b-41d4-a716-446655440000'));
        self::assertFalse(\is_uuid([]));
        self::assertFalse(\is_uuid('invalid'));
    }
}

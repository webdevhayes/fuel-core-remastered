<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;

final class RouteResolutionCoverageTest extends TestCase
{
    private array $routes;
    private array $routing;
    private array $server;
    private mixed $input;
    protected function setUp(): void
    {
        $this->routes = \Router::$routes;
        $this->routing = \Config::get('routing', []);
        $this->server = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTPS'] = 'off';
        $this->input = (new \ReflectionProperty(\Input::class, 'instance'))->getValue();
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, new \Input_Instance());
        \Router::$routes = [];
        \Request::reset_request(true);
        \Request::active(null);
    }
    protected function tearDown(): void
    {
        \Router::$routes = $this->routes;
        \Config::set('routing', $this->routing);
        $_SERVER = $this->server;
        (new \ReflectionProperty(\Input::class, "instance"))->setValue(null, $this->input);
        \Request::reset_request(true);
        \Request::active(null);
    }
    public function testNamedAndShortcutParametersTranslateAndRespectCase(): void
    {
        $r = new \Route('articles/:slug/(:num)', 'post/show/$1/$2', false);
        self::assertSame($r, $r->parse(\Request::forge('ARTICLES/news/42', false)));
        self::assertSame(['post', 'show', 'news', '42'], $r->segments);
        self::assertSame(['slug' => 'news'], $r->named_params);
        $r = new \Route('articles/(:num)', 'post/show/$1', true);
        self::assertFalse($r->parse(\Request::forge('ARTICLES/42', false)));
        self::assertFalse($r->parse(\Request::forge('articles/no-number', false)));
        self::assertSame($r, $r->parse(\Request::forge('articles/42', false)));
        self::assertSame(['post', 'show', '42'], $r->segments);
        foreach ([':any' => 'a/b', ':everything' => 'abc', ':alnum' => 'a42', ':alpha' => 'abc', ':decimal' => '-1.5', ':segment' => 'abc'] as $shortcut => $value) {
            $r = new \Route('x/('.$shortcut.')', 'result/$1');
            self::assertSame($r, $r->parse(\Request::forge('x/'.$value, false)), $shortcut);
        }
    }
    public function testRootClosureAndVerbRoutesSelectOnlyMatchingRequests(): void
    {
        $r = new \Route('_root_', 'home/index');
        self::assertSame($r, $r->parse(\Request::forge('', false)));
        self::assertSame(['home', 'index'], $r->segments);
        $closure = static fn () => 'response';
        $r = new \Route('ping', $closure);
        self::assertSame($r, $r->parse(\Request::forge('ping', false)));
        self::assertSame($closure, $r->callable);
        $get = new \Route('endpoint', 'read');
        $post = new \Route('endpoint', 'write');
        $r = new \Route('endpoint', [['GET', $get, false], ['POST', $post]]);
        self::assertSame($get, $r->parse(\Request::forge('endpoint', false, 'GET')));
        self::assertSame($post, $r->parse(\Request::forge('endpoint', false, 'POST')));
        self::assertFalse($r->parse(\Request::forge('endpoint', false, 'DELETE')));
        $clone = clone $r;
        self::assertNotSame($get, $clone->translation[0][1]);
        self::assertSame(['read'], $clone->translation[0][1]->segments);
    }
    public function testRouteRegistrationOrderAliasesReverseParametersAndDeletion(): void
    {
        \Router::add(null);
        \Router::add('last', 'home');
        \Router::add(['first' => 'home', 'second' => 'home'], null, true);
        self::assertSame(['first', 'second', 'last'], array_keys(\Router::$routes));
        \Router::add('articles/(:slug)', ['post/show/$1', 'name' => 'article']);
        self::assertSame('https://example.test/articles/news', \Router::get('article', ['slug' => 'news']));
        \Router::add('numbers/([0-9]+)/(?P<word>[a-z]+)', ['home', 'name' => 'number']);
        self::assertSame('https://example.test/numbers/42/hello', \Router::get('number', ['$1' => 42, 'word' => 'hello']));
        self::assertSame('https://example.test/numbers/7/', \Router::get('number', [7]));
        self::assertNull(\Router::get('missing'));
        $r = new \Route('direct', 'home');
        \Router::add('direct', $r);
        self::assertSame($r, \Router::$routes['direct']);
        \Router::delete(['first', 'second'], true);
        self::assertArrayNotHasKey('first', \Router::$routes);
        \Router::add('UPPER', 'home');
        \Router::delete('upper', false);
        self::assertArrayNotHasKey('UPPER', \Router::$routes);
        self::assertArrayHasKey('last', \Router::$routes);
    }
    public function testControllerResolutionFindsLongestClassAndPassesMethodParameters(): void
    {
        if (!class_exists('Controller_Coveragecatalog', false)) eval('class Controller_Coveragecatalog {}');
        $match = \Router::process(\Request::forge('coveragecatalog/show/12', false), false);
        self::assertSame('Controller_Coveragecatalog', $match->controller);
        self::assertSame('coveragecatalog', $match->controller_path);
        self::assertSame('show', $match->action);
        self::assertSame(['12'], $match->method_params);
        self::assertNull(\Router::process(\Request::forge('coveragecontrollerdoesnotexist', false), false));
        $closure = static fn () => 'ok';
        \Router::add('ready', $closure);
        self::assertSame($closure, \Router::process(\Request::forge('ready', false))->callable);
    }
    public function testRecursiveTranslationsResolveAndCyclesTerminate(): void
    {
        if (!class_exists('Controller_Coveragecatalog', false)) eval('class Controller_Coveragecatalog {}');
        \Config::set('routing.recursive', true);
        \Router::add(['start' => 'middle', 'middle' => 'coveragecatalog/show', 'cycle-a' => 'cycle-b', 'cycle-b' => 'cycle-a']);
        self::assertSame('show', \Router::process(\Request::forge('start', false))->action);
        self::assertNull(\Router::process(\Request::forge('cycle-a', false)));
    }
    public function testExtensionStrippingCanBeEnabledDisabledOrRestricted(): void
    {
        $request = \Request::forge('files/report.json', false);
        \Request::active($request);
        try {
            foreach ([[true, 'report'], [['.json'], 'report'], [false, 'report.json'], [['.xml'], 'report.json']] as [$strip, $expected]) {
                $r = new \Route('files/(.+)', 'download/$1', true, $strip);
                $r->matched('files/report.json');
                self::assertSame(['download', $expected], $r->segments);
            }
        } finally { \Request::active(null); }
    }
    public function testModuleRoutesKeepErrorsSeparateAndRespectReplacementOwnership(): void
    {
        $original = new \Route('_500_', 'error/server');
        \Router::add_module_routes('Coverage', [
            '_404_' => ['error/notfound', 'name' => 'ignored'],
            '_500_' => $original,
            '_root_' => 'coverage/index',
            'coverage/already' => 'coverage/already',
            'item' => ['coverage/item', 'name' => 'coverage-item'],
        ]);
        self::assertSame(['coverage', 'coverage/already', 'coverage-item'], array_keys(\Router::$routes));
        $errors = \Router::module_error_routes('COVERAGE');
        self::assertSame('error/notfound', $errors['_404_']->translation);
        self::assertNotSame($original, $errors['_500_']);
        \Router::add('coverage-item', 'application/item');
        \Router::remove_module_routes('coverage');
        self::assertSame(['coverage-item'], array_keys(\Router::$routes));
        self::assertSame([], \Router::module_error_routes('coverage'));
        \Router::add_module_routes('coverage', ['late' => 'coverage/late'], false);
        self::assertSame(['coverage-item', 'coverage/late'], array_keys(\Router::$routes));
        \Router::remove_module_routes('coverage');
        $this->expectException(\InvalidArgumentException::class);
        \Router::add_module_routes('coverage', ['bad' => ['coverage/bad', 'name' => '_404_']]);
    }
    public function testModuleDefaultControllerAndNamedControllerResolution(): void
    {
        $old = \Config::get('module_paths', []);
        $path = FUEL_TEST_TMP.'routing-module/';
        mkdir($path.'coveragefallback/classes/controller', 0700, true);
        file_put_contents($path.'coveragefallback/classes/controller/coveragefallback.php', '<?php namespace Coveragefallback; class Controller_Coveragefallback {}');
        file_put_contents($path.'coveragefallback/classes/controller/specific.php', '<?php namespace Coveragefallback; class Controller_Specific {}');
        \Config::set('module_paths', [$path]);
        try {
            $match = \Router::process(\Request::forge('coveragefallback/list/12', false), false);
            self::assertSame('coveragefallback', $match->module);
            self::assertSame('Coveragefallback\\Controller_Coveragefallback', $match->controller);
            self::assertSame('list', $match->action);
            self::assertSame(['12'], $match->method_params);
            $match = \Router::process(\Request::forge('coveragefallback', false), false);
            self::assertNull($match->action);
            self::assertSame('', $match->controller_path);
            $match = \Router::process(\Request::forge('coveragefallback/specific/show', false), false);
            self::assertSame('Coveragefallback\\Controller_Specific', $match->controller);
            self::assertSame('show', $match->action);
        } finally {
            \Module::unload('coveragefallback');
            \Config::set('module_paths', $old);
        }
    }
    public function testControllerAutoloaderFailuresFromOutsideCorePropagate(): void
    {
        $loader = static function ($class) {
            if ($class === 'CoverageThrowingController') throw new \RuntimeException('external loader failure');
        };
        spl_autoload_register($loader, true, true);
        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('external loader failure');
            (new \ReflectionMethod(\Router::class, 'check_class'))->invoke(null, 'CoverageThrowingController');
        } finally { spl_autoload_unregister($loader); }
    }
    public function testCoreAutoloaderFailuresAllowControllerFallback(): void
    {
        $path = FUEL_TEST_TMP.'routing-errors/core/classes/';
        mkdir($path, 0700, true);
        file_put_contents($path.'autoloader.php', '<?php throw new RuntimeException("missing controller");');
        $loader = static function ($class) use ($path) {
            if ($class === 'CoverageMissingController') require $path.'autoloader.php';
        };
        spl_autoload_register($loader, true, true);
        try {
            self::assertFalse((new \ReflectionMethod(\Router::class, 'check_class'))->invoke(null, 'CoverageMissingController'));
        } finally { spl_autoload_unregister($loader); }
    }}

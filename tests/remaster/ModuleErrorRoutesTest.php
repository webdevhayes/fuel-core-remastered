<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

final class ModuleErrorRoutesTest extends TestCase
{
	private array $routes;
	private array $modules;
	private array $routing;
	private string $language;
	private array $server;
	private string $modulePath;

	protected function setUp(): void
	{
		$this->routes = \Router::$routes;
		$this->modules = \Config::get('module_paths', array());
		$this->routing = \Config::get('routing', array());
		$this->language = \Config::get('language', 'en');
		$this->server = $_SERVER;
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->modulePath = FUEL_TEST_TMP.'scope-modules-'.bin2hex(random_bytes(5)).DS;
		mkdir($this->modulePath, 0700, true);
		\Config::set('module_paths', array($this->modulePath));
		\Config::set('routing.module_routes', false);
		\Config::set('language', 'en');
		\Request::reset_request(true);
		\Request::active(null);
		\Router::$routes = array();
		foreach (array(403, 404, 500) as $status)
		{
			\Router::add('_'.$status.'_', static fn () => new \Response('app-'.$status, $status));
		}
		foreach (array('scopea', 'scopeb') as $module)
		{
			mkdir($this->modulePath.$module.'/config', 0700, true);
			$code = '<?php return array(';
			foreach (array(403, 404, 500) as $status)
			{
				$code .= var_export('_'.$status.'_', true).' => static fn () => new \\Response('.var_export($module.'-'.$status, true).', '.$status.'),';
			}
			$code .= "'ok' => static fn () => new \\Response('ok'),);";
			file_put_contents($this->modulePath.$module.'/config/routes.php', $code);
		}
	}

	protected function tearDown(): void
	{
		\Event::instance()->unregister('request_created');
		\Event::instance()->unregister('request_started');
		\Event::instance()->unregister('request_finished');
		\Request::reset_request(true);
		\Request::active(null);
		foreach (array('scopea', 'scopeb', 'scopebroken') as $module)
		{
			\Module::unload($module);
		}
		\Router::$routes = $this->routes;
		\Config::set('module_paths', $this->modules);
		\Config::set('routing', $this->routing);
		\Config::set('language', $this->language);
		$_SERVER = $this->server;
	}

	public function testConstructionDoesNotReplaceApplicationErrorRoutes(): void
	{
		$global = \Router::$routes['_404_'];
		\Request::forge('scopea/ok');
		self::assertSame($global, \Router::$routes['_404_']);
	}

	public function testNestedModulesReturnToOuterErrorScope(): void
	{
		\Router::add('scopea/run', static function ($outer) {
			self::assertSame('scopea-404', \Request::forge('_404_')->execute()->response()->body());
			\Router::add('scopeb/run', static function ($inner) {
				self::assertSame('scopeb-403', \Request::forge('_403_')->execute()->response()->body());
				self::assertSame('scopeb-500', \Request::forge('_500_')->execute()->response()->body());
				return new \Response('inner');
			});
			self::assertSame('inner', \Request::forge('scopeb/run')->execute()->response()->body());
			self::assertSame($outer, \Request::active());
			self::assertSame('scopea-404', \Request::forge('_404_')->execute()->response()->body());
			return new \Response('outer');
		});
		self::assertSame('outer', \Request::forge('scopea/run')->execute()->response()->body());
		self::assertNull(\Request::active());
		self::assertSame('app-404', (\Router::$routes['_404_']->translation)()->body());
	}

	public function testOrdinaryModuleLoadKeepsErrorsScoped(): void
	{
		\Config::set('routing.module_routes', true);
		$global = \Router::$routes['_404_'];
		$configRoutes = \Config::get('routes', array());
		\Module::load('scopea');
		self::assertSame($global, \Router::$routes['_404_']);
		self::assertArrayHasKey('scopea/ok', \Router::$routes);
		self::assertSame($configRoutes, \Config::get('routes', array()));
		\Module::unload('scopea');
		self::assertSame($global, \Router::$routes['_404_']);
		self::assertArrayNotHasKey('scopea/ok', \Router::$routes);
	}

	public function testErrorAndFinishedEventRestoreActiveRequestAndLanguage(): void
	{
		\Router::add('scopea/run', static function ($outer) {
			\Router::add('scopeb/fail', static function () {
				\Config::set('language', 'fr');
				throw new \Error('fixture secret');
			});
			try { \Request::forge('scopeb/fail')->execute(); self::fail('Expected Error.'); }
			catch (\Error $e) { self::assertSame('fixture secret', $e->getMessage()); }
			self::assertSame($outer, \Request::active());
			self::assertSame('en', \Config::get('language'));
			self::assertSame('scopea-403', \Request::forge('_403_')->execute()->response()->body());
			\Event::instance()->register('request_finished', static function () { \Config::set('language', 'de'); throw new \Error('finished'); });
			try { \Request::forge('scopeb/ok')->execute(); self::fail('Expected event Error.'); }
			catch (\Error $e) { self::assertSame('finished', $e->getMessage()); }
			finally { \Event::instance()->unregister('request_finished'); }
			self::assertSame($outer, \Request::active());
			self::assertSame('en', \Config::get('language'));
			return new \Response('outer');
		});
		\Request::forge('scopea/run')->execute();
	}

	public function testMissingModuleRoutePreservesErrorOriginAfterFullReset(): void
	{
		try { \Request::forge('scopeb/missing')->execute(); self::fail('Expected missing route.'); }
		catch (\HttpNotFoundException $error)
		{
			\Request::reset_request(true);
			self::assertSame('scopeb-404', \Request::error_response($error)->body());
		}
		self::assertNull(\Request::active());
	}

	public function testFailedMainConstructorDoesNotPoisonNextRequest(): void
	{
		mkdir($this->modulePath.'scopebroken/config', 0700, true);
		file_put_contents($this->modulePath.'scopebroken/config/routes.php', '<?php throw new \\Error("bad module config");');
		try { \Request::forge('scopebroken/any'); self::fail('Expected config Error.'); }
		catch (\Error $e) { self::assertSame('bad module config', $e->getMessage()); }
		self::assertNull(\Request::main());
		self::assertNull(\Request::active());
		self::assertSame('ok', \Request::forge('scopea/ok')->execute()->response()->body());
	}

	public function testCreatedAndStartedEventErrorsRestoreTheOuterScope(): void
	{
		\Router::add('scopea/events', static function ($outer) {
			foreach (array('request_created', 'request_started') as $event)
			{
				$children = $outer->children();
				\Event::instance()->register($event, static function () use ($event) {
					\Config::set('language', 'fr');
					\Request::active(null);
					throw new \Error($event);
				});
				try { \Request::forge('scopeb/ok')->execute(); self::fail('Expected event Error.'); }
				catch (\Error $error) { self::assertSame($event, $error->getMessage()); }
				finally { \Event::instance()->unregister($event); }
				self::assertSame($outer, \Request::active());
				self::assertSame($outer, \Request::main());
				self::assertSame('en', \Config::get('language'));
				if ($event === 'request_created') self::assertSame($children, $outer->children());
				self::assertSame('scopeb-500', \Request::error_response($error)->body());
				self::assertSame('scopea-404', \Request::forge('_404_')->execute()->response()->body());
			}
			return new \Response('events');
		});
		self::assertSame('events', \Request::forge('scopea/events')->execute()->response()->body());
	}

	public function testNestedConstructorErrorRestoresOuterState(): void
	{
		mkdir($this->modulePath.'scopebroken/config', 0700, true);
		file_put_contents($this->modulePath.'scopebroken/config/routes.php', '<?php \\Config::set("language", "fr"); \\Request::active(null); throw new \\Error("nested config");');
		\Router::add('scopea/constructor', static function ($outer) {
			try { new \Request('scopebroken/any'); self::fail('Expected constructor Error.'); }
			catch (\Error $error) { self::assertSame('nested config', $error->getMessage()); }
			self::assertSame($outer, \Request::active());
			self::assertSame($outer, \Request::main());
			self::assertSame('en', \Config::get('language'));
			self::assertSame('scopea-404', \Request::forge('_404_')->execute()->response()->body());
			return new \Response('constructor');
		});
		\Request::forge('scopea/constructor')->execute();
	}

	public function testErrorOriginsSurvivePropagationAndMissingModuleOverrideFallsBack(): void
	{
		file_put_contents($this->modulePath.'scopeb/config/routes.php', '<?php return array("_404_" => static fn () => new \\Response("scopeb-404", 404));');
		\Router::add('scopea/propagate', static function () { return \Request::forge('scopeb/missing')->execute()->response(); });
		try { \Request::forge('scopea/propagate')->execute(); self::fail('Expected missing route.'); }
		catch (\HttpNotFoundException $error)
		{
			self::assertSame('scopeb-404', \Request::error_response($error)->body());
		}
		\Router::add('scopeb/forbidden', static function () { throw new \HttpNoAccessException(); });
		try { \Request::forge('scopeb/forbidden')->execute(); self::fail('Expected forbidden route.'); }
		catch (\HttpNoAccessException $error)
		{
			self::assertSame('app-403', \Request::error_response($error)->body());
		}
		self::assertNull(\Request::active());
	}

	public function testNestedMatchesDoNotMutateAnOuterRoute(): void
	{
		$nested = new \Route('scoped/(:num)', static fn ($request) => new \Response($request->uri->get()));
		\Router::add('scoped/(:num)', array(array('GET', $nested)));
		$first = \Request::forge('scoped/1');
		$firstRoute = $first->route;
		$firstSegments = $firstRoute->segments;
		$second = \Request::forge('scoped/2');
		self::assertNotSame($firstRoute, $second->route);
		self::assertSame($firstSegments, $firstRoute->segments);
		self::assertSame('scoped/1', $first->execute()->response()->body());
		self::assertSame('scoped/2', $second->execute()->response()->body());
	}

	public function testProtectedApplicationExceptionResponseRemainsSupported(): void
	{
		\Router::$routes = array();
		$error = new class extends \HttpException {
			protected function response() { return new \Response('application override', 409); }
		};
		$response = \Request::error_response($error);
		self::assertSame('application override', $response->body());
		self::assertSame(409, $response->status);
	}

	public function testModuleReloadRemovesOldRoutesAndUnloadPreservesLaterApplicationReplacement(): void
	{
		\Router::add_module_routes('scopea', array('old' => static fn () => 'old'));
		\Router::add_module_routes('scopea', array('new' => static fn () => 'new'));
		self::assertArrayNotHasKey('scopea/old', \Router::$routes);
		self::assertArrayHasKey('scopea/new', \Router::$routes);
		\Router::add('scopea/new', static fn () => 'application replacement');
		$replacement = \Router::$routes['scopea/new'];
		\Module::unload('scopea');
		self::assertSame($replacement, \Router::$routes['scopea/new']);
		self::assertSame('application replacement', ($replacement->translation)());
	}

	public function testInvalidModuleRegistrationPreservesThePreviousSet(): void
	{
		\Router::add_module_routes('scopea', array('old' => static fn () => 'old', '_404_' => static fn () => 'old error'));
		$before = \Router::$routes;
		$errors = \Router::module_error_routes('scopea');
		try
		{
			\Router::add_module_routes('scopea', array('new' => static fn () => 'new', 'alias' => array('name' => '_404_', 'other')));
			self::fail('A module cannot claim an application error alias.');
		}
		catch (\InvalidArgumentException $error) {}
		self::assertSame($before, \Router::$routes);
		self::assertSame($errors, \Router::module_error_routes('scopea'));
	}
}

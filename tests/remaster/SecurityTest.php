<?php
declare(strict_types=1);

namespace Fuel\Core\Tests\Remaster;

use Fuel\Core\Security;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SecurityTest extends TestCase
{
	private $securityConfig;
	private array $server;
	private array $cookies;
	private $input;

	protected function setUp(): void
	{
		$this->securityConfig = \Config::get('security');
		$this->server = $_SERVER;
		$this->cookies = $_COOKIE;
		$this->input = (new \ReflectionProperty(\Fuel\Core\Input::class, 'instance'))->getValue();
		\Config::set('security.csrf_rotate', true);
		SecurityProbe::resetTokens('old-token', 'old-token');
	}

	protected function tearDown(): void
	{
		\Config::set('security', $this->securityConfig);
		$_SERVER = $this->server;
		$_COOKIE = $this->cookies;
		(new \ReflectionProperty(\Fuel\Core\Input::class, 'instance'))->setValue(null, $this->input);
		SecurityProbe::resetTokens(false, false);
	}

	public function testDefaultUnsafeMethodsIncludePatch(): void
	{
		$config = require COREPATH.'config/config.php';
		self::assertSame(array('post', 'put', 'patch', 'delete'), $config['security']['csrf_autoload_methods']);
		self::assertFalse($config['security']['csrf_autoload']);
	}

	private function request(string $method, array $json = array()): void
	{
		$_SERVER = array('REQUEST_METHOD' => $method, 'CONTENT_TYPE' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest');
		$_COOKIE = array('fuel_csrf_token' => 'old-token');
		$input = (new \ReflectionClass(\Fuel\Core\Input_Instance::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty($input, 'input_json'))->setValue($input, $json);
		(new \ReflectionProperty(\Fuel\Core\Input::class, 'instance'))->setValue(null, $input);
		\Config::set('security.csrf_autoload', true);
		\Config::set('security.csrf_bad_request_on_fail', false);
		\Config::set('security.csrf_rotate', false);
	}

	#[DataProvider('unsafeMethods')]
	public function testAutomaticChecksRejectUnverifiedJsonAjaxRequests(string $method): void
	{
		$this->request($method);
		$this->expectException(\Fuel\Core\SecurityException::class);
		SecurityProbe::_init();
	}

	#[DataProvider('unsafeMethods')]
	public function testAutomaticChecksAcceptExplicitValidJsonTokens(string $method): void
	{
		$this->request($method, array('fuel_csrf_token' => 'old-token'));
		SecurityProbe::_init();
		self::assertSame('old-token', SecurityProbe::fetch_token());
	}

	public static function unsafeMethods(): array
	{
		return array(array('POST'), array('PUT'), array('PATCH'), array('DELETE'));
	}

	public function testAutomaticProtectionRemainsAnApplicationOptIn(): void
	{
		$this->request('PATCH');
		\Config::set('security.csrf_autoload', false);
		SecurityProbe::_init();
		self::assertSame(0, SecurityProbe::$rotations);
	}

	public function testSafeMethodIsNotRequiredToPresentAToken(): void
	{
		$this->request('GET');
		SecurityProbe::_init();
		self::assertSame(0, SecurityProbe::$rotations);
	}

	public function testArrayCookieCannotValidateAgainstArrayJsonInput(): void
	{
		$this->request('PATCH', array('fuel_csrf_token' => array('bad')));
		$_COOKIE['fuel_csrf_token'] = array('bad');
		$this->expectException(\Fuel\Core\SecurityException::class);
		SecurityProbe::_init();
	}

	public function testValidTokenRotatesOnce(): void
	{
		self::assertTrue(SecurityProbe::check_token('old-token'));
		self::assertTrue(SecurityProbe::check_token('old-token'));
		self::assertSame(1, SecurityProbe::$rotations);
	}

	public function testInvalidTokenDoesNotRotateAnOtherwiseValidToken(): void
	{
		self::assertFalse(SecurityProbe::check_token('wrong'));
		self::assertSame(0, SecurityProbe::$rotations);
		self::assertSame('old-token', SecurityProbe::fetch_token());
	}

	public function testMalformedAndMissingCookieTokensCannotValidate(): void
	{
		foreach (array(false, '', array('token'), 1, new \stdClass()) as $invalid)
		{
			SecurityProbe::resetTokens($invalid, 'next-token');
			self::assertFalse(SecurityProbe::check_token($invalid));
			self::assertSame(0, SecurityProbe::$rotations);
		}
	}

	public function testDisabledRotationReusesExistingTokenWhenFetched(): void
	{
		\Config::set('security.csrf_rotate', false);
		SecurityProbe::resetTokens('old-token', false);
		self::assertTrue(SecurityProbe::check_token('old-token'));
		self::assertSame('old-token', SecurityProbe::fetch_token());
		self::assertSame(0, SecurityProbe::$rotations);
	}

	public function testFreshValidRequestRotatesWhenConfigured(): void
	{
		SecurityProbe::resetTokens('old-token', false);
		self::assertTrue(SecurityProbe::check_token('old-token'));
		self::assertSame('next-token', SecurityProbe::fetch_token());
		self::assertSame(1, SecurityProbe::$rotations);
	}

	public function testTokenGenerationKeepsLegacyWireFormat(): void
	{
		$first = Security::generate_token();
		self::assertMatchesRegularExpression('/\A[0-9a-f]{128}\z/', $first);
		self::assertNotSame($first, Security::generate_token());
	}

	public function testNullTagStrippingRetainsEmptyStringBehavior(): void
	{
		self::assertSame('', Security::strip_tags(null));
	}

	public function testGeneratedJavascriptExecutesWithoutCookieConfusionOrGlobals(): void
	{
		SecurityProbe::setTokenName('fuel_csrf_token');
		$payload = array('fetch' => SecurityProbe::js_fetch_token(), 'set' => SecurityProbe::js_set_token());
		SecurityProbe::setTokenName('</script>"\'&');
		$payload['hostile'] = SecurityProbe::js_fetch_token();
		$process = proc_open(array(getenv('FUEL_TEST_NODE') ?: 'node', __DIR__.'/fixtures/csrf-helpers.cjs'), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
		self::assertIsResource($process, 'Node.js is required for generated JavaScript regression tests.');
		fwrite($pipes[0], json_encode($payload, JSON_THROW_ON_ERROR));
		fclose($pipes[0]);
		$output = stream_get_contents($pipes[1]);
		$error = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		self::assertSame(0, proc_close($process), $output.$error);
		self::assertSame("CSRF JavaScript checks passed\n", $output);
	}
}

class SecurityProbe extends Security
{
	public static int $rotations = 0;

	public static function resetTokens($old, $current): void
	{
		static::$csrf_old_token = $old;
		static::$csrf_token = $current;
		static::$csrf_token_key = 'fuel_csrf_token';
		static::$rotations = 0;
	}

	public static function setTokenName(string $name): void
	{
		static::$csrf_token_key = $name;
	}

	public static function set_token($rotate = true)
	{
		if ($rotate)
		{
			static::$rotations++;
			static::$csrf_token = 'next-token';
		}
		else
		{
			static::$csrf_token = static::$csrf_old_token;
		}
	}
}

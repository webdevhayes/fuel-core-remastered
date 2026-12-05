<?php
declare(strict_types=1);

namespace Fuel\Core\Tests\Remaster;

use Fuel\Core\Security;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SessionCsrfTest extends TestCase
{
	private array $security;
	private array $server;
	private array $cookies;
	private mixed $input;
	private array $configCache;
	private array $sessions = array();

	protected function setUp(): void
	{
		$this->security = \Config::get('security');
		$this->configCache = (new \ReflectionProperty(\Config::class, 'itemcache'))->getValue();
		$this->server = $_SERVER;
		$this->cookies = $_COOKIE;
		$this->input = (new \ReflectionProperty(\Fuel\Core\Input::class, 'instance'))->getValue();
		$_COOKIE = array();
		$_SERVER = array('REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'Fuel CSRF tests');
		\Config::set('security.csrf_mode', 'session');
		\Config::set('security.csrf_autoload', false);
		\Config::set('security.csrf_keys', array('current' => str_repeat('a', 32)));
		\Config::set('security.csrf_key_id', 'current');
		\Config::set('security.csrf_token_ttl', 7200);
		\Config::set('security.csrf_exemptions', array());
		SessionCsrfProbe::reset($this->session(), 2000000000);
	}

	protected function tearDown(): void
	{
		foreach ($this->sessions as $session)
		{
			if ($session->get_state() === 'started')
			{
				$session->close(false);
			}
		}
		\Config::set('security', $this->security);
		(new \ReflectionProperty(\Config::class, 'itemcache'))->setValue(null, $this->configCache);
		$_SERVER = $this->server;
		$_COOKIE = $this->cookies;
		(new \ReflectionProperty(\Fuel\Core\Input::class, 'instance'))->setValue(null, $this->input);
		SessionCsrfProbe::reset(null, 0);
	}

	private function session(mixed $cookie = false): \Session_File
	{
		$config = require COREPATH.'config/session.php';
		$config['driver'] = 'file';
		$config['file'] = array('cookie_name' => 'csrf_'.bin2hex(random_bytes(6)), 'path' => FUEL_TEST_TMP.'tmp', 'gc_probability' => 0);
		if ($cookie !== false)
		{
			$_COOKIE[$config['file']['cookie_name']] = $cookie;
		}
		$config['match_ua'] = false;
		$config['rotation_time'] = false;
		$session = new \Session_File($config);
		$session->start();
		$this->sessions[] = $session;
		return $session;
	}

	private function input(string $method, array $body = array(), array $json = array(), array $query = array()): void
	{
		$_SERVER['REQUEST_METHOD'] = $method;
		$input = (new \ReflectionClass(\Fuel\Core\Input_Instance::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty($input, 'input_'.strtolower($method)))->setValue($input, $body);
		(new \ReflectionProperty($input, 'input_json'))->setValue($input, $json);
		(new \ReflectionProperty($input, 'input_get'))->setValue($input, $query);
		(new \ReflectionProperty($input, 'detected_uri'))->setValue($input, 'api/items');
		(new \ReflectionProperty(\Fuel\Core\Input::class, 'instance'))->setValue(null, $input);
	}

	public function testTokensAreBoundToSessionAndDoNotRevealItsIdentity(): void
	{
		$token = SessionCsrfProbe::fetch_token();
		self::assertMatchesRegularExpression('/\Av1\.current\.[0-9]+\.[0-9a-f]{64}\.[0-9a-f]{64}\z/', $token);
		self::assertTrue(SessionCsrfProbe::check_token($token));
		self::assertStringNotContainsString(SessionCsrfProbe::$session->key(), $token);
		self::assertStringNotContainsString(SessionCsrfProbe::$session->csrf_binding(), $token);
		SessionCsrfProbe::reset($this->session(), 2000000000);
		self::assertFalse(SessionCsrfProbe::check_token($token));
	}

	public function testInjectedLegacyDoubleSubmitCookieCannotAuthenticateSessionMode(): void
	{
		$_COOKIE['fuel_csrf_token'] = 'attacker-chosen-value';
		(new \ReflectionProperty(Security::class, 'csrf_old_token'))->setValue(null, 'attacker-chosen-value');
		self::assertFalse(SessionCsrfProbe::check_token('attacker-chosen-value'));
	}

	public function testRepeatedChecksAndSeparateTabTokensRemainValid(): void
	{
		$first = SessionCsrfProbe::fetch_token();
		SessionCsrfProbe::set_token(true);
		$second = SessionCsrfProbe::fetch_token();
		self::assertNotSame($first, $second);
		for ($attempt = 0; $attempt < 3; $attempt++)
		{
			self::assertTrue(SessionCsrfProbe::check_token($first));
			self::assertTrue(SessionCsrfProbe::check_token($second));
		}
		self::assertSame($second, SessionCsrfProbe::fetch_token());
	}

	public function testForcedSessionRotationInvalidatesTokensAndRefreshesCachedToken(): void
	{
		$token = SessionCsrfProbe::fetch_token();
		SessionCsrfProbe::$session->rotate();
		self::assertFalse(SessionCsrfProbe::check_token($token));
		$replacement = SessionCsrfProbe::fetch_token();
		self::assertNotSame($token, $replacement);
		self::assertTrue(SessionCsrfProbe::check_token($replacement));
	}

	public function testAutomaticIdRotationPreservesTheBinding(): void
	{
		$session = SessionCsrfProbe::$session;
		$token = SessionCsrfProbe::fetch_token();
		$before = $session->key();
		$keys = (new \ReflectionProperty($session, 'keys'))->getValue($session);
		$keys['created'] -= 100;
		(new \ReflectionProperty($session, 'keys'))->setValue($session, $keys);
		$session->set_config('rotation_time', 1);
		$session->rotate(false);
		self::assertNotSame($before, $session->key());
		self::assertTrue(SessionCsrfProbe::check_token($token));
	}

	public function testConcurrentFirstReadsOfLegacyPayloadDeriveTheSameBinding(): void
	{
		$session = SessionCsrfProbe::$session;
		$first = clone $session;
		$second = clone $session;
		self::assertSame($first->csrf_binding(), $second->csrf_binding());
		SessionCsrfProbe::$session = $first;
		$token = SessionCsrfProbe::fetch_token();
		SessionCsrfProbe::$session = $second;
		self::assertTrue(SessionCsrfProbe::check_token($token));
		// Clones are snapshots, not registered as request shutdown handlers.
	}

	public function testExpiryIsEnforcedAtTheBoundaryAndFutureTokensAreRejected(): void
	{
		$token = SessionCsrfProbe::fetch_token();
		SessionCsrfProbe::$clock += 7199;
		self::assertTrue(SessionCsrfProbe::check_token($token));
		SessionCsrfProbe::$clock++;
		self::assertFalse(SessionCsrfProbe::check_token($token));
		SessionCsrfProbe::$clock = 1999999999;
		self::assertFalse(SessionCsrfProbe::check_token($token));
	}

	public function testKeyRotationAcceptsRetainedKeysUntilExpiryOrRemoval(): void
	{
		$old = SessionCsrfProbe::fetch_token();
		\Config::set('security.csrf_keys', array('current' => str_repeat('a', 32), 'next' => str_repeat('b', 32)));
		\Config::set('security.csrf_key_id', 'next');
		$new = SessionCsrfProbe::fetch_token();
		self::assertStringStartsWith('v1.next.', $new);
		self::assertTrue(SessionCsrfProbe::check_token($old));
		self::assertTrue(SessionCsrfProbe::check_token($new));
		\Config::set('security.csrf_keys', array('next' => str_repeat('b', 32)));
		self::assertFalse(SessionCsrfProbe::check_token($old));
		self::assertTrue(SessionCsrfProbe::check_token($new));
	}

	#[DataProvider('malformedTokens')]
	public function testMalformedTokensFailClosed(mixed $token): void
	{
		self::assertFalse(SessionCsrfProbe::check_token($token));
	}

	public static function malformedTokens(): array
	{
		return array(array(''), array(false), array(array('bad')), array(new \stdClass()), array(str_repeat('a', 10000)), array('v2.current.2000000000.'.str_repeat('a', 64).'.'.str_repeat('b', 64)));
	}

	public function testTamperedPayloadAndMacAreRejected(): void
	{
		$token = SessionCsrfProbe::fetch_token();
		self::assertFalse(SessionCsrfProbe::check_token(str_replace('2000000000', '1999999999', $token)));
		$token[strlen($token) - 1] = $token[strlen($token) - 1] === 'a' ? 'b' : 'a';
		self::assertFalse(SessionCsrfProbe::check_token($token));
	}

	#[DataProvider('unsafeMethods')]
	public function testUnsafeJsonAndAjaxRequireATokenEvenIfLegacyMethodListIsEmpty(string $method): void
	{
		\Config::set('security.csrf_autoload_methods', array());
		$_SERVER['CONTENT_TYPE'] = 'application/json';
		$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
		$token = SessionCsrfProbe::fetch_token();
		$this->input($method);
		self::assertFalse(SessionCsrfProbe::check_request());
		$this->input($method, array(), array('fuel_csrf_token' => $token));
		self::assertTrue(SessionCsrfProbe::check_request());
	}

	public static function unsafeMethods(): array
	{
		return array(array('POST'), array('PUT'), array('PATCH'), array('DELETE'));
	}

	public function testUnsafeTransportCannotBeHiddenBySafeMethodOverride(): void
	{
		$token = SessionCsrfProbe::fetch_token();
		$this->input('POST');
		\Config::set('security.allow_x_headers', true);
		$_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] = 'GET';
		self::assertFalse(SessionCsrfProbe::check_request());
		$this->input('POST', array(), array('fuel_csrf_token' => $token));
		self::assertTrue(SessionCsrfProbe::check_request());
	}

	#[DataProvider('malformedSessionCookies')]
	public function testMalformedSessionCookieIsDiscardedBeforeDecoding(mixed $cookie): void
	{
		$session = $this->session($cookie);
		self::assertSame('started', $session->get_state());
		self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/D', $session->key());
	}

	public static function malformedSessionCookies(): array
	{
		return array(array(array('invalid')), array(true), array(123), array(''), array(str_repeat('a', 4097)));
	}

	public function testSessionModeRejectsUnencryptedCookieBeforeDecoding(): void
	{
		$config = require COREPATH.'config/session.php';
		$config['driver'] = 'file';
		$config['encrypt_cookie'] = false;
		$config['file'] = array('cookie_name' => 'unprotected', 'path' => FUEL_TEST_TMP.'tmp', 'gc_probability' => 0);
		$_COOKIE['unprotected'] = 'malformed-serialized-input';
		$session = new \Session_File($config);
		$this->expectException(\Session_Exception::class);
		$this->expectExceptionMessage('encrypted session cookies');
		$session->start();
	}

	public function testFormTokensWorkButQueryAndCookieTokensDoNot(): void
	{
		$token = SessionCsrfProbe::fetch_token();
		$this->input('POST', array(), array(), array('fuel_csrf_token' => $token));
		$_COOKIE['fuel_csrf_token'] = $token;
		self::assertFalse(SessionCsrfProbe::check_request());
		$this->input('POST', array('fuel_csrf_token' => $token));
		self::assertTrue(SessionCsrfProbe::check_request());
	}

	public function testExplicitExemptionRequiresIndependentStrictVerification(): void
	{
		$this->input('POST');
		$calls = array();
		\Config::set('security.csrf_exemptions', array(array('method' => 'POST', 'uri' => 'api/items', 'verify' => static function ($method, $uri) use (&$calls) {
			$calls[] = array($method, $uri);
			return true;
		})));
		self::assertTrue(SessionCsrfProbe::check_request());
		self::assertSame(array(array('POST', 'api/items')), $calls);
		\Config::set('security.csrf_exemptions', array(array('method' => 'POST', 'uri' => 'api/items', 'verify' => static fn () => 'authenticated')));
		self::assertFalse(SessionCsrfProbe::check_request());
		\Config::set('security.csrf_exemptions', array(array('method' => 'POST', 'uri' => 'api/items', 'verify' => static fn () => false)));
		self::assertFalse(SessionCsrfProbe::check_request());
		\Config::set('security.csrf_exemptions', array(array('method' => 'POST', 'uri' => 'api/other', 'verify' => static fn () => true)));
		self::assertFalse(SessionCsrfProbe::check_request());
	}

	public function testExemptionWithoutVerifierIsRejected(): void
	{
		$this->input('POST');
		\Config::set('security.csrf_exemptions', array(array('method' => 'POST', 'uri' => 'api/items')));
		$this->expectException(\SecurityException::class);
		SessionCsrfProbe::check_request();
	}

	public function testDuplicateExemptionPoliciesCannotSilentlyChooseOneVerifier(): void
	{
		$this->input('POST');
		\Config::set('security.csrf_exemptions', array(
			array('method' => 'POST', 'uri' => 'api/items', 'verify' => static fn () => true),
			array('method' => 'POST', 'uri' => 'api/items', 'verify' => static fn () => false),
		));
		$this->expectException(\SecurityException::class);
		$this->expectExceptionMessage('Duplicate');
		SessionCsrfProbe::check_request();
	}

	#[DataProvider('invalidConfiguration')]
	public function testInvalidModeOrKeysCannotDowngradeProtection(string $setting, mixed $value): void
	{
		\Config::set('security.'.$setting, $value);
		$this->expectException(\SecurityException::class);
		SessionCsrfProbe::fetch_token();
	}

	public static function invalidConfiguration(): array
	{
		return array(
			array('csrf_mode', 'sessions'), array('csrf_mode', false), array('csrf_mode', null),
			array('csrf_keys', array()), array('csrf_keys', array('current' => 'short')),
			array('csrf_key_id', '../current'), array('csrf_key_id', 'missing'),
			array('csrf_keys', array('current' => str_repeat('a', 32), 'invalid.id' => str_repeat('b', 32))),
			array('csrf_token_ttl', 0), array('csrf_token_ttl', '7200'), array('csrf_token_ttl', 86401),
			array('csrf_token_key', array('bad'))
		);
	}

	public function testSessionJavascriptDeliversExplicitTokenAndNeverReadsCookies(): void
	{
		$token = SessionCsrfProbe::fetch_token();
		self::assertStringContainsString($token, SessionCsrfProbe::js_fetch_token());
		self::assertStringNotContainsString('document.cookie', SessionCsrfProbe::js_fetch_token());
		self::assertStringContainsString($token, SessionCsrfProbe::js_set_token());
	}
}

class SessionCsrfProbe extends Security
{
	public static ?\Session_Driver $session = null;
	public static int $clock = 0;

	public static function reset(?\Session_Driver $session, int $clock): void
	{
		static::$session = $session;
		static::$clock = $clock;
		static::$csrf_token_key = 'fuel_csrf_token';
		static::$csrf_old_token = false;
		static::$csrf_token = false;
	}

	protected static function csrf_session()
	{
		return static::$session;
	}

	protected static function csrf_time()
	{
		return static::$clock;
	}
}

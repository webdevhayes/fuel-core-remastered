<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

trait BackendSessionCoverageAccess
{
    public function encodeValue(mixed $value): string { return $this->_serialize($value); }
    public function decodeCookie(): mixed { return $this->_get_cookie(); }
    public function transition(string $state): mixed { return $this->_change_state($state); }
    public function refresh(): mixed { return $this->read(); }
    public function unstarted(): static { return new static($this->config + [$this->config['driver'] => $this->config]); }
    public function cookieFor(string $id): string { return $this->_serialize([$id]); }
    public function readPayload(string $id): mixed
    {
        $read = '_read_'.$this->get_config('driver');
        return $this->_unserialize($this->$read($id));
    }
    public function writePayload(string $id, mixed $payload): void
    {
        $write = '_write_'.$this->get_config('driver');
        $this->$write($id, $this->_serialize($payload));
    }
}
final class BackendSessionCoverageFile extends \Session_File { use BackendSessionCoverageAccess; }
final class BackendSessionCoverageMemcached extends \Session_Memcached { use BackendSessionCoverageAccess; }
final class BackendSessionCoverageRedis extends \Session_Redis { use BackendSessionCoverageAccess; }
final class BackendSessionCoverageCookie extends \Session_Cookie { use BackendSessionCoverageAccess; }
final class BackendSessionCookieFileTransport extends \Session_Cookie
{
    protected function _get_cookie() { return unserialize(file_get_contents($this->config['transport_path']), ['allowed_classes' => false]); }
}
final class BackendSessionRedisFalseMissClient
{
    public function __construct(private \Redis_Db $backend) {}
    public function get($id) { $value = $this->backend->get($id); return $value === null ? false : $value; }
    public function __call($method, $arguments) { return $this->backend->$method(...$arguments); }
}

final class BackendSessionLifecycleCoverageTest extends TestCase
{
    private array $state;
    private array $sessions = [];
    private array $ids = [];
    private string $cookieName;
    private string $redisName;
    private string $directory;

    protected function setUp(): void
    {
        \Config::load('db', true);
        $this->state = [\Config::get('db'), $_COOKIE, $_SERVER,
            (new \ReflectionProperty(\Input::class, 'instance'))->getValue(),
            (new \ReflectionProperty(\Redis_Db::class, 'instances'))->getValue()];
        $this->cookieName = 'backend_session_'.bin2hex(random_bytes(8));
        $this->redisName = 'backend-session-'.bin2hex(random_bytes(8));
        $this->directory = FUEL_TEST_TMP.$this->cookieName;
        mkdir($this->directory, 0700);
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'backend-session-test'] + $_SERVER;
        $_COOKIE = [];
    }

    protected function tearDown(): void
    {
        foreach ($this->sessions as $session) {
            foreach (['session_id', 'previous_id'] as $key) {
                if ($id = $session->key($key)) { $this->ids[] = $id; }
            }
            if ($session->get_state() === 'started') { $session->close(false); }
            if ($session instanceof \Session_Memcached) {
                $client = (new \ReflectionProperty($session, 'memcached'))->getValue($session);
                if ($client instanceof \Memcached) {
                    foreach (array_unique($this->ids) as $id) { $client->delete($this->cookieName.'_'.$id); }
                }
            } elseif ($session instanceof \Session_Redis) {
                $client = (new \ReflectionProperty($session, 'redis'))->getValue($session);
                if ($client instanceof \Redis_Db) {
                    foreach (array_unique($this->ids) as $id) { $client->del($id); }
                }
            }
        }
        \Config::set('db', $this->state[0]);
        $_COOKIE = $this->state[1];
        $_SERVER = $this->state[2];
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, $this->state[3]);
        (new \ReflectionProperty(\Redis_Db::class, 'instances'))->setValue(null, $this->state[4]);
    }

    public static function drivers(): iterable
    {
        foreach (['file', 'memcached', 'redis'] as $driver) { yield $driver => [$driver]; }
    }

    private function session(string $driver, ?string $id = null, array $extra = []): \Session_Driver
    {
        $config = require COREPATH.'config/session.php';
        $config['driver'] = $driver;
        $config['match_ua'] = $config['match_ip'] = $config['enable_cookie'] = $config['encrypt_cookie'] = false;
        $config['rotation_time'] = false;
        $config['file'] = ['cookie_name' => $this->cookieName, 'path' => $this->directory, 'gc_probability' => 0];
        $config['cookie']['cookie_name'] = $this->cookieName;
        if ($driver === 'memcached') {
            $host = getenv('FUEL_TEST_MEMCACHED_HOST');
            self::assertNotEmpty($host, 'Set FUEL_TEST_MEMCACHED_HOST for required session integration coverage.');
            $config['memcached'] = ['cookie_name' => $this->cookieName, 'servers' => [['host' => $host, 'port' => (int) (getenv('FUEL_TEST_MEMCACHED_PORT') ?: 11211), 'weight' => 100]]];
        }
        if ($driver === 'redis') {
            $host = getenv('FUEL_TEST_REDIS_HOST');
            self::assertNotEmpty($host, 'Set FUEL_TEST_REDIS_HOST for required session integration coverage.');
            \Config::set('db.redis.'.$this->redisName, ['hostname' => $host, 'port' => (int) (getenv('FUEL_TEST_REDIS_PORT') ?: 6379), 'timeout' => 2, 'database' => 0]);
            $config['redis'] = ['cookie_name' => $this->cookieName, 'database' => $this->redisName];
        }
        $class = __NAMESPACE__.'\\BackendSessionCoverage'.ucfirst($driver);
        $session = new $class($extra + $config);
        $_COOKIE = $id === null ? [] : [$this->cookieName => $session->cookieFor($id)];
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, null);
        $session->start();
        $this->sessions[] = $session;
        $this->ids[] = $session->key();
        return $session;
    }

    #[DataProvider('drivers')]
    public function testBackendPersistsAndDestroysData(string $driver): void
    {
        $session = $this->session($driver);
        $session->set('value', ['id' => 42]);
        $id = $session->key();
        $session->close();
        $loaded = $this->session($driver, $id);
        self::assertSame(['id' => 42], $loaded->get('value'));
        $loaded->set('value', 'updated');
        $loaded->close();
        $loaded = $this->session($driver, $id);
        self::assertSame('updated', $loaded->get('value'));
        $loaded->destroy();
        self::assertNull($this->session($driver, $id)->get('value'));
    }

    #[DataProvider('drivers')]
    public function testRotationPreservesThePreviousCookie(string $driver): void
    {
        $session = $this->session($driver);
        $session->set('value', 'retained');
        $id = $session->key();
        $session->close();
        $rotating = $this->session($driver, $id);
        $rotating->rotate(true);
        self::assertNotSame($id, $rotating->key());
        $this->ids[] = $rotating->key();
        $rotating->close();
        $loaded = $this->session($driver, $id);
        self::assertSame('retained', $loaded->get('value'));
        self::assertSame($rotating->key(), $loaded->key());
    }

    public static function invalidPayloads(): iterable
    {
        foreach (['file', 'memcached', 'redis'] as $driver) {
            foreach (['malformed', 'expired', 'ip_hash', 'user_agent', 'missing-referral'] as $kind) { yield [$driver, $kind]; }
        }
    }

    #[DataProvider('invalidPayloads')]
    public function testInvalidStoredSessionCannotRestoreUserData(string $driver, string $kind): void
    {
        $session = $this->session($driver);
        $session->set('authenticated', true);
        $id = $session->key();
        $session->close();
        $payload = $session->readPayload($id);
        if ($kind === 'malformed') { $payload = ['invalid']; }
        elseif ($kind === 'expired') { $payload[0]['updated'] = time() - 86400 * 30; }
        elseif ($kind === 'missing-referral') { $payload = ['rotated_session_id' => str_repeat('f', 32)]; }
        else { $payload[0][$kind] = 'changed'; }
        $session->writePayload($id, $payload);
        self::assertNull($this->session($driver, $id, ['match_ip' => $kind === 'ip_hash', 'match_ua' => $kind === 'user_agent'])->get('authenticated'));
    }

    public function testMemcachedRuntimeErrorsPropagateWithoutSilentlyLosingWrites(): void
    {
        $session = $this->session('memcached');
        $session->set('value', 'must report failure');
        $property = new \ReflectionProperty($session, 'memcached');
        $original = $property->getValue($session);
        $listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        self::assertIsResource($listener, $error);
        $port = (int) substr(strrchr(stream_socket_get_name($listener, false), ':'), 1);
        $unresponsive = new \Memcached();
        $unresponsive->setOption(\Memcached::OPT_CONNECT_TIMEOUT, 100);
        $unresponsive->setOption(\Memcached::OPT_POLL_TIMEOUT, 100);
        $unresponsive->setOption(\Memcached::OPT_RECV_TIMEOUT, 100000);
        $unresponsive->setOption(\Memcached::OPT_SEND_TIMEOUT, 100000);
        $unresponsive->addServer('127.0.0.1', $port);
        $property->setValue($session, $unresponsive);
        try {
            $session->close();
            self::fail('A failed backend write must be reported.');
        } catch (\FuelException $exception) {
            self::assertStringContainsString('on write', $exception->getMessage());
        } finally {
            $property->setValue($session, $original);
            fclose($listener);
        }
    }

    public function testMissingMemcachedEntryCannotReportSuccessfulDeletion(): void
    {
        $session = $this->session('memcached');
        $session->set('value', 'not yet persisted');
        $this->expectException(\FuelException::class);
        $this->expectExceptionMessage('on delete');
        $session->destroy();
    }

    public function testFileGarbageCollectionOnlyDeletesExpiredSessionFiles(): void
    {
        $session = $this->session('file', null, ['expiration_time' => 60]);
        $expired = $this->directory.'/'.$this->cookieName.'_expired';
        $current = $this->directory.'/'.$this->cookieName.'_current';
        $other = $this->directory.'/other-file';
        foreach ([$expired, $current, $other] as $file) { file_put_contents($file, 'fixture'); }
        touch($expired, time() - 86400); touch($other, time() - 86400);
        $session->set_config('gc_probability', 100);
        mt_srand(1);
        self::assertTrue($session->gc());
        self::assertFileDoesNotExist($expired);
        self::assertFileExists($current); self::assertFileExists($other);
        unlink($current); unlink($other);
        $normalized = $session->_validate_config(['cookie_name' => null, 'path' => $this->directory, 'gc_probability' => 101]);
        self::assertSame('fuelfid', $normalized['cookie_name']);
        self::assertSame(5, $normalized['gc_probability']);
        $this->expectException(\FuelException::class);
        $session->_validate_config(['path' => $this->directory.'/missing']);
    }

    public function testRedisConfigurationValidatesNamesRatherThanValues(): void
    {
        $session = $this->session('redis');
        $normalized = $session->_validate_config(['cookie_name' => null, 'database' => null]);
        self::assertSame('fuelrid', $normalized['cookie_name']);
        self::assertSame('default', $normalized['database']);
        self::assertSame($this->redisName, $session->_validate_config(['database' => $this->redisName])['database']);
    }

    public function testDriverStateGuardsAndNonExpiringFlashLifecycle(): void
    {
        $session = $this->session('file');
        self::assertFalse($session->unstarted()->csrf_binding());
        self::assertTrue($session->transition('gc'));
        $session->set_flash('retained', 'value'); $id = $session->key(); $session->close();
        $loaded = $this->session('file', $id, ['flash_auto_expire' => false]);
        self::assertSame('value', $loaded->get_flash('retained', null, false));
        $loaded->close(); $loaded->transition('destroyed');
        self::assertSame('destroyed', $loaded->get_state());
        $this->expectException(\FuelException::class);
        $loaded->transition('not-a-valid-state');
    }

    public static function cookiePayloads(): iterable
    {
        yield [[42], false]; yield [123, false]; yield ['invalid', false];
        yield [str_repeat('a', 32), [str_repeat('a', 32)]];
        yield [[], false];
    }

    #[DataProvider('cookiePayloads')]
    public function testLegacyCookieFormatValidationRejectsInvalidPayloads(mixed $value, mixed $expected): void
    {
        $session = $this->session('file');
        $_COOKIE[$this->cookieName] = $session->encodeValue($value);
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, null);
        self::assertSame($expected, $session->decodeCookie());
    }

    public static function cookieRejections(): iterable { yield ['expired']; yield ['ip']; yield ['ua']; }

    #[DataProvider('cookieRejections')]
    public function testCookieSessionsRejectExpiredAndChangedClientPayloads(string $reason): void
    {
        $session = $this->session('cookie'); $session->close(false);
        $keys = ['session_id' => str_repeat('a', 32), 'updated' => $reason === 'expired' ? time() - 864000 : time(), 'ip_hash' => 'wrong', 'user_agent' => 'wrong'];
        $config = require COREPATH.'config/session.php';
        $config['driver'] = 'cookie'; $config['encrypt_cookie'] = false; $config['enable_cookie'] = false;
        $config['match_ip'] = $reason === 'ip'; $config['match_ua'] = $reason === 'ua';
        $config['cookie']['cookie_name'] = $this->cookieName;
        $_COOKIE[$this->cookieName] = $session->encodeValue([$keys, ['authenticated' => true], []]);
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, null);
        $loaded = new BackendSessionCoverageCookie($config); $loaded->start(); $this->sessions[] = $loaded;
        self::assertNull($loaded->get('authenticated'));
        self::assertSame('fuelcid', $loaded->_validate_config(['cookie_name' => null])['cookie_name']);
    }

    public function testCustomCookieTransportStillRejectsMalformedPayloads(): void
    {
        $path = $this->directory.'/transport'; file_put_contents($path, serialize([]));
        $config = require COREPATH.'config/session.php';
        $config['driver'] = 'cookie'; $config['enable_cookie'] = false; $config['transport_path'] = $path;
        $session = new BackendSessionCookieFileTransport($config); $session->start(); $this->sessions[] = $session;
        self::assertNull($session->get('authenticated'));
    }

    public function testCookieSizeLimitAndExpireOnCloseAreEnforced(): void
    {
        $session = $this->session('cookie', null, ['enable_cookie' => true, 'expire_on_close' => true]);
        $session->set('value', 'small'); $session->close();
        self::assertSame('closed', $session->get_state());
        $session = $this->session('cookie', null, ['enable_cookie' => true]);
        $session->set('oversized', str_repeat('x', 5000));
        $this->expectException(\FuelException::class);
        $this->expectExceptionMessage('exceeds 4Kb');
        $session->close();
    }

    public function testFileConfigurationRejectsAReadOnlyDirectory(): void
    {
        $session = $this->session('file');
        chmod($this->directory, 0500);
        try { $this->expectException(\FuelException::class); $session->_validate_config(['path' => $this->directory]); }
        finally { chmod($this->directory, 0700); }
    }

    public function testRedisMissingInitialRecordCreatesAFreshSession(): void
    {
        self::assertNull($this->session('redis', str_repeat('e', 32))->get('authenticated'));
    }

    public function testRedisClientFalseMissContractRejectsMissingInitialAndReferralRecords(): void
    {
        $session = $this->session('redis');
        $property = new \ReflectionProperty($session, 'redis'); $backend = $property->getValue($session);
        $property->setValue($session, new BackendSessionRedisFalseMissClient($backend));
        try {
            $missing = bin2hex(random_bytes(16));
            $_COOKIE[$this->cookieName] = $session->cookieFor($missing);
            (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, null);
            self::assertSame($session, $session->refresh());
            self::assertNull($session->get('authenticated'));
            $referral = bin2hex(random_bytes(16)); $this->ids[] = $referral;
            $session->writePayload($referral, ['rotated_session_id' => $missing]);
            $_COOKIE[$this->cookieName] = $session->cookieFor($referral);
            (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, null);
            self::assertSame($session, $session->refresh());
            self::assertNull($session->get('authenticated'));
        } finally { $property->setValue($session, $backend); }
    }

    public function testBackendConfigurationValidationPreservesDefaultsAndRejectsInvalidServers(): void
    {
        $session = $this->session('memcached');
        $defaults = $session->_validate_config(['memcached' => ['cookie_name' => null, 'servers' => []]]);
        self::assertSame('fuelmid', $defaults['cookie_name']);
        self::assertSame(0, $defaults['servers']['default']['weight']);
        $normalized = $session->_validate_config(['memcached' => ['servers' => [['host' => '127.0.0.1', 'port' => 11211, 'weight' => -1]], 'unknown' => 'ignored']]);
        self::assertSame(0, $normalized['servers'][0]['weight']);
        self::assertArrayNotHasKey('unknown', $normalized);
        self::assertSame(2592000, (new BackendSessionCoverageMemcached(['expiration_time' => 86400 * 365, 'memcached' => $defaults]))->get_config('expiration_time'));
    }

    public static function invalidServers(): iterable
    {
        yield [['port' => 11211]];
        yield [['host' => false, 'port' => 11211]];
        yield [['host' => '127.0.0.1', 'port' => 1024]];
        yield [['host' => '127.0.0.1', 'port' => 65536]];
    }

    #[DataProvider('invalidServers')]
    public function testInvalidMemcachedServerConfigurationFailsClearly(array $server): void
    {
        $session = $this->session('memcached');
        $this->expectException(\FuelException::class);
        $session->_validate_config(['memcached' => ['servers' => [$server]]]);
    }
}

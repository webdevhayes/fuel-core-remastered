<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\PreserveGlobalState;

final class DatabaseSessionCoverageProbe extends \Session_Db
{
    public function cookieFor(string $id): string { return $this->_serialize([$id]); }
    public function encodePayload(mixed $payload): string { return $this->_serialize($payload); }
    public function decodePayload(string $payload): mixed { return $this->_unserialize($payload); }
}

final class DatabaseSessionLifecycleCoverageTest extends TestCase
{
    private \Database_Connection $db;
    private string $connection;
    private string $cookieName;
    private array $state;
    private array $sessions = [];

    protected function setUp(): void
    {
        \Config::load('db', true);
        $this->state = [\Config::get('db'), $_SERVER, $_COOKIE, (new \ReflectionProperty(\Input::class, 'instance'))->getValue()];
        $this->connection = 'session-db-'.bin2hex(random_bytes(5));
        $this->cookieName = 'coverage_db_'.bin2hex(random_bytes(5));
        $this->db = \Database_Connection::instance($this->connection, ['type' => 'pdo', 'connection' => ['dsn' => 'sqlite::memory:'], 'identifier' => '"', 'charset' => null]);
        \Config::set('db.active', $this->connection);
        $this->db->query(\DB::UPDATE, 'CREATE TABLE coverage_sessions (session_id TEXT PRIMARY KEY, previous_id TEXT, user_agent TEXT, ip_hash TEXT, created INTEGER, updated INTEGER, payload TEXT)', false);
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'session-coverage'] + $_SERVER;
        $_COOKIE = [];
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, null);
    }

    protected function tearDown(): void
    {
        foreach ($this->sessions as $session) {
            if ($session->get_state() === 'started') { $session->close(false); }
        }
        $this->db->disconnect();
        unset(\Database_Connection::$instances[$this->connection]);
        \Config::set('db', $this->state[0]);
        $_SERVER = $this->state[1];
        $_COOKIE = $this->state[2];
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, $this->state[3]);
    }

    private function session(?string $id = null, array $extra = []): DatabaseSessionCoverageProbe
    {
        $config = require COREPATH.'config/session.php';
        $config['driver'] = 'db';
        $config['db'] = ['cookie_name' => $this->cookieName, 'database' => $this->connection, 'table' => 'coverage_sessions', 'gc_probability' => 0];
        $config['match_ip'] = false;
        $config['match_ua'] = false;
        $config['enable_cookie'] = false;
        $config['encrypt_cookie'] = false;
        $config['rotation_time'] = false;
        $config = $extra + $config;
        $session = new DatabaseSessionCoverageProbe($config);
        $_COOKIE = $id === null ? [] : [$this->cookieName => $session->cookieFor($id)];
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, null);
        $session->start();
        $this->sessions[] = $session;
        return $session;
    }

    public function testDatabaseSessionPersistsDataAndFlashAcrossRequests(): void
    {
        $session = $this->session();
        $session->set('user', ['id' => 42]);
        $session->set_flash('notice', 'saved');
        $id = $session->key();
        $session->close();
        $loaded = $this->session($id);
        self::assertSame(['id' => 42], $loaded->get('user'));
        self::assertSame('saved', $loaded->get_flash('notice'));
        $loaded->delete('user');
        self::assertNull($loaded->get('user'));
        $loaded->delete_flash('notice');
        self::assertNull($loaded->get_flash('notice'));
        $loaded->close();
        self::assertSame(1, (int) \DB::select(\DB::expr('COUNT(*) AS total'))->from('coverage_sessions')->execute()->get('total'));
    }

    public function testRotationKeepsPreviousCookieReadable(): void
    {
        $session = $this->session();
        $session->set('value', 'retained');
        $old = $session->key();
        $session->close();
        $rotating = $this->session($old);
        $rotating->rotate(true);
        $new = $rotating->key();
        self::assertNotSame($old, $new);
        $rotating->close();
        $loaded = $this->session($old);
        self::assertSame($new, $loaded->key());
        self::assertSame('retained', $loaded->get('value'));
        $loaded->destroy();
        self::assertSame(0, (int) \DB::select(\DB::expr('COUNT(*) AS total'))->from('coverage_sessions')->execute()->get('total'));
    }

    public function testUnknownSessionCookieCreatesANewSession(): void
    {
        $session = $this->session(str_repeat('a', 32));
        $session->set('value', 'fresh');
        self::assertNotSame(str_repeat('a', 32), $session->key());
        self::assertSame('fresh', $session->get('value'));
    }

    public function testConcurrentWriterRecoversARecordRotatedByAnotherRequest(): void
    {
        $original = $this->session();
        $original->set('value', 'original');
        $id = $original->key();
        $original->close();
        $stale = $this->session($id);
        $rotating = $this->session($id);
        $rotating->rotate(true);
        $rotating->close();
        $newId = $rotating->key();
        $stale->set('value', 'stale writer recovered');
        $stale->close();
        $loaded = $this->session($newId);
        self::assertSame('stale writer recovered', $loaded->get('value'));
    }

    public static function invalidPayloads(): iterable
    {
        yield ['malformed', []];
        yield ['expired', []];
        yield ['ip_hash', ['match_ip' => true]];
        yield ['user_agent', ['match_ua' => true]];
    }

    #[DataProvider('invalidPayloads')]
    public function testInvalidStoredPayloadDoesNotAuthenticateARequest(string $kind, array $config): void
    {
        $original = $this->session();
        $original->set('authenticated', true);
        $id = $original->key();
        $original->close();
        $payload = $original->decodePayload(\DB::select('payload')->from('coverage_sessions')->where('session_id', $id)->execute()->get('payload'));
        if ($kind === 'malformed') { $payload = ['invalid']; }
        elseif ($kind === 'expired') { $payload[0]['updated'] = time() - 86400 * 30; }
        else { $payload[0][$kind] = 'changed'; }
        \DB::update('coverage_sessions')->set(['payload' => $original->encodePayload($payload)])->where('session_id', $id)->execute();
        self::assertNull($this->session($id, $config)->get('authenticated'));
    }

    public function testDestroyedConcurrentRecordCannotBeRecreatedByAStaleWriter(): void
    {
        $original = $this->session();
        $original->set('value', 'original');
        $id = $original->key();
        $original->close();
        $stale = $this->session($id);
        \DB::delete('coverage_sessions')->execute();
        $stale->set('value', 'stale');
        $stale->close();
        self::assertSame(0, (int) \DB::select(\DB::expr('COUNT(*) AS total'))->from('coverage_sessions')->execute()->get('total'));
        self::assertNull($this->session($id)->get('value'));
    }

    public function testDatabaseWriteErrorsPropagate(): void
    {
        $session = $this->session();
        $session->set('value', 'not persisted');
        $this->db->query(\DB::UPDATE, 'DROP TABLE coverage_sessions', false);
        $this->expectException(\Database_Exception::class);
        $session->close();
    }

    public function testNestedFlashValuesNamespacesAndKeepDeleteOperations(): void
    {
        $session = $this->session();
        $session->set_flash('notice.first', 'first');
        $session->set_flash('notice.second', 'second');
        self::assertSame('first', $session->get_flash('notice.first', null, false));
        self::assertSame('second', $session->get_flash('notice.second', null, true));
        self::assertSame($session, $session->keep_flash('notice'));
        self::assertSame($session, $session->keep_flash(null));
        self::assertArrayHasKey('notice', $session->get_flash(null));
        self::assertSame('computed', $session->get_flash('missing', static fn () => 'computed'));
        self::assertSame($session, $session->delete_flash(null));
        self::assertSame([], $session->get_flash(null));
        $session->set_flash_id('alternate');
        self::assertSame('alternate', $session->get_flash_id());
        $session->set(['first' => 1, 'second' => 2]);
        self::assertSame(2, $session->get('second'));
        self::assertSame($session, $session->delete('first'));
        $session->delete('second');
        self::assertSame([], $session->get(null));
    }

    public function testInvalidFlashNamesFailClearly(): void
    {
        $session = $this->session();
        $this->expectException(\FuelException::class);
        $session->set_flash('', 'value');
    }

    public function testRuntimeConfigurationIsNormalized(): void
    {
        $session = $this->session();
        $validated = $session->_validate_config(['gc_probability' => 200, 'cookie_name' => '', 'database' => null,
            'cookie_path' => '', 'expiration_time' => 0, 'rotation_time' => 0, 'flash_id' => '', 'cookie_domain' => 123]);
        self::assertSame(['gc_probability' => 5, 'cookie_name' => 'fueldid', 'database' => $this->connection,
            'cookie_path' => '/', 'expiration_time' => 86400 * 365 * 2, 'rotation_time' => 300,
            'flash_id' => 'flash', 'cookie_domain' => '123'], $validated);
        self::assertSame($session, $session->set_config('flash_id', 'runtime'));
        self::assertSame('runtime', $session->get_config('flash_id'));
        $session->set_config('unknown-setting', 'ignored');
        self::assertNull($session->get_config('unknown-setting'));
    }

    public function testInvalidTableConfigurationFailsClearly(): void
    {
        $session = $this->session();
        $this->expectException(\FuelException::class);
        $session->_validate_config(['table' => false]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testGarbageCollectionDeletesExpiredRecords(): void
    {
        $session = $this->session();
        $session->set('value', 'expired');
        $session->close();
        \DB::update('coverage_sessions')->set(['updated' => 0])->execute();
        $session->set_config('gc_probability', 100);
        mt_srand(1);
        self::assertTrue($session->gc());
        self::assertSame(0, (int) \DB::select(\DB::expr('COUNT(*) AS total'))->from('coverage_sessions')->execute()->get('total'));
        self::assertNull((new class extends \Session_Driver {})->gc());
    }

    public function testMissingDatabaseConfigurationFailsClearly(): void
    {
        $session = $this->session();
        \Config::set('db.active', false);
        $this->expectException(\FuelException::class);
        $session->_validate_config(['database' => false]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSessionFacadeUsesTheConfiguredDatabaseDriver(): void
    {
        \Config::load('session', true);
        \Config::set('session.auto_initialize', false);
        class_exists('Session');
        $config = require COREPATH.'config/session.php';
        $config['auto_initialize'] = true;
        $config['driver'] = 'db';
        $config['db'] = ['cookie_name' => $this->cookieName, 'database' => $this->connection, 'table' => 'coverage_sessions', 'gc_probability' => 0];
        $config['file'] = ['cookie_name' => $this->cookieName, 'path' => FUEL_TEST_TMP.'tmp', 'gc_probability' => 0];
        $config['enable_cookie'] = false;
        $config['encrypt_cookie'] = false;
        $config['rotation_time'] = false;
        \Config::set('session', $config);
        self::assertNull(\Session::key());
        self::assertFalse(\Session::active());
        \Session::_init();
        $session = \Session::instance();
        $this->sessions[] = $session;
        self::assertSame($session, \Session::forge('db'));
        self::assertSame($session, \Session::instance($this->cookieName));
        self::assertFalse(\Session::instance('missing'));
        self::assertTrue(\Session::active());
        self::assertFalse(\Session::active('missing'));
        self::assertSame($session, \Session::start());
        self::assertSame($session, \Session::set('name', 'Ada'));
        self::assertSame('Ada', \Session::get('name'));
        self::assertNotNull(\Session::key());
        self::assertSame($session, \Session::set_flash('notice', 'saved'));
        self::assertSame('saved', \Session::get_flash('notice'));
        self::assertSame($session, \Session::keep_flash());
        self::assertSame($session, \Session::delete_flash());
        self::assertSame($session, \Session::delete('name'));
        self::assertSame($session, \Session::rotate());
        self::assertSame($session, \Session::close(false));
        self::assertSame($session, \Session::reset());
        self::assertSame($session, \Session::start());
        self::assertSame($session, \Session::destroy());
        $factory = \Closure::bind(static fn () => new \Session(), null, \Session::class);
        self::assertInstanceOf(\Session::class, $factory());
        $this->expectException(\FuelException::class);
        \Session::forge('file');
    }
}

<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

final class ConfigurationStorageLifecycleCoverageTest extends TestCase
{
    public function testDatabaseConfigurationInsertUpdateMissingAndQueryFailure(): void
    {
        \Config::load('db', true);
        $oldDb = \Config::get('db');
        $oldConfig = \Config::get('config');
        $name = 'config-storage-'.bin2hex(random_bytes(5));
        $db = \Database_Connection::instance($name, ['type' => 'pdo', 'connection' => ['dsn' => 'sqlite::memory:'], 'identifier' => '"', 'charset' => null]);
        try {
            \Config::set('config', ['database' => $name, 'table_name' => 'configuration']);
            $db->query(\DB::UPDATE, 'CREATE TABLE configuration (identifier TEXT PRIMARY KEY, config TEXT, hash TEXT)', false);
            $config = new \Config_Db('coverage');
            self::assertSame('coverage', $config->group());
            self::assertSame([], $config->load());
            self::assertTrue($config->save(['value' => 'first', 'nested' => ['count' => 42]]));
            self::assertSame(['value' => 'first', 'nested' => ['count' => 42]], $config->load());
            self::assertTrue($config->save(['value' => 'updated']));
            self::assertSame(['value' => 'updated'], $config->load());
            $db->query(\DB::UPDATE, 'DROP TABLE configuration', false);
            try { $config->load(); self::fail('Missing database table must fail.'); }
            catch (\Database_Exception $error) { self::assertStringNotContainsString('SELECT', $error->getMessage()); }
        } finally {
            $db->disconnect(); unset(\Database_Connection::$instances[$name]);
            \Config::set('db', $oldDb); \Config::set('config', $oldConfig);
        }
    }

    public function testDatabasePathVariablesRoundTripWithoutBreakingSerialization(): void
    {
        $old = \Config::get('config');
        $name = 'config-path-'.bin2hex(random_bytes(5));
        $db = \Database_Connection::instance($name, ['type' => 'pdo', 'connection' => ['dsn' => 'sqlite::memory:'], 'identifier' => '"', 'charset' => null]);
        try {
            \Config::set('config', ['database' => $name, 'table_name' => 'configuration']);
            $db->query(\DB::UPDATE, 'CREATE TABLE configuration (identifier TEXT PRIMARY KEY, config TEXT, hash TEXT)', false);
            $config = new \Config_Db('paths');
            $value = ['path' => APPPATH.'nested', 'nested' => ['path' => COREPATH.'classes', 'number' => 8]];
            self::assertTrue($config->save($value));
            self::assertSame($value, $config->load());
        } finally { $db->disconnect(); unset(\Database_Connection::$instances[$name]); \Config::set('config', $old); }
    }

    public function testMemcachedConfigurationUsesTheRealServiceAndVariableHelpers(): void
    {
        $host = getenv('FUEL_TEST_MEMCACHED_HOST');
        self::assertNotFalse($host, 'A disposable Memcached service is required.');
        $old = \Config::get('config.memcached');
        \Config::set('config.memcached', ['servers' => [['host' => $host, 'port' => (int) (getenv('FUEL_TEST_MEMCACHED_PORT') ?: 11211), 'weight' => 1]]]);
        require_once __DIR__.'/fixtures/config-memcached-access.php';
        ConfigMemcachedCoverageAccess::configure([['host' => $host, 'port' => (int) (getenv('FUEL_TEST_MEMCACHED_PORT') ?: 11211), 'weight' => 1]]);
        ConfigMemcachedCoverageAccess::_init();
        $id = bin2hex(random_bytes(8));
        $config = new ConfigMemcachedCoverageAccess($id);
        try {
            self::assertSame([], $config->load());
            self::assertSame($id, $config->group());
            $config->save(['nested' => ['value' => '<config>']]);
            self::assertSame(['nested' => ['value' => '<config>']], $config->load());
            self::assertSame(APPPATH.'file', $config->parse('%APPPATH%file'));
            self::assertSame(['nested' => ['path' => '%APPPATH%file'], 'count' => 4], $config->prepare(['nested' => ['path' => APPPATH.'file'], 'count' => 4]));
            ConfigMemcachedCoverageAccess::_init();
            self::assertSame(['nested' => ['value' => '<config>']], $config->load());
            $client = ConfigMemcachedCoverageAccess::replaceClient(new class {
                public function set($key, $value, $expiration) { return false; }
                public function getResultCode() { return 47; }
            });
            try { $config->save(['must' => 'fail']); self::fail('Rejected writes must be reported.'); }
            catch (\FuelException $error) { self::assertStringContainsString('47', $error->getMessage()); }
            finally { ConfigMemcachedCoverageAccess::replaceClient($client); }
        } finally { ConfigMemcachedCoverageAccess::client()->delete('coverage-config_'.$id); \Config::set('config.memcached', $old); }
    }
}

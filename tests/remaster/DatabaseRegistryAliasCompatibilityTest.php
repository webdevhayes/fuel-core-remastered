<?php
namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

/** A consumer-supplied PDO boundary registered under a different logical name. */
final class RegistryAliasFixtureConnection extends \Database_PDO_Connection
{
    public array $queries = [];
    public function __construct()
    {
        $this->_instance = 'fixture-no-io';
        $this->_identifier = '"';
        $this->_config = ['enable_cache' => false, 'table_prefix' => ''];
    }
    public function connect() { throw new \LogicException('The fixture must not open a network connection.'); }
    public function disconnect() { return true; }
    public function query($type, $sql, $as_object, $caching = null)
    {
        $this->queries[] = $sql;
        return new \Database_PDO_Cached([['marker' => 'fixture']], $sql, false);
    }
}

final class DatabaseRegistryAliasCompatibilityTest extends TestCase
{
    private array $config;
    private array $instances;
    private array $created = [];
    protected function setUp(): void
    {
        \Config::load('db', true);
        $this->config = \Config::get('db');
        $this->instances = \Database_Connection::$instances;
    }
    protected function tearDown(): void
    {
        foreach ($this->created as $connection) $connection->disconnect();
        \Database_Connection::$instances = $this->instances;
        \Config::set('db', $this->config);
    }
    private function registerFixture(): RegistryAliasFixtureConnection
    {
        $alias = 'consumer-fixture-'.bin2hex(random_bytes(4));
        $fixture = new RegistryAliasFixtureConnection();
        \Database_Connection::$instances[$alias] = $fixture;
        \Config::set('db.active', $alias);
        return $fixture;
    }
    private function sqlite(string $alias, array $extra = []): \Database_Connection
    {
        $internal = 'internal-'.bin2hex(random_bytes(5));
        $db = \Database_Connection::instance($internal, $extra + ['type' => 'pdo', 'connection' => ['dsn' => 'sqlite::memory:'], 'identifier' => '"', 'charset' => null]);
        unset(\Database_Connection::$instances[$internal]);
        \Database_Connection::$instances[$alias] = $db;
        $this->created[] = $db;
        return $db;
    }
    private function seed(\Database_Connection $connection, string $marker): void
    {
        $connection->query(0, 'CREATE TABLE alias_fixture (marker TEXT)', false);
        $connection->query(\DB::INSERT, 'INSERT INTO alias_fixture VALUES ('.$connection->quote($marker).')', false);
        $connection->reset_read_consistency();
    }
    public function testMinimalConsumerConnectionSupportsSelectFactoriesWithoutExecutingEarly(): void
    {
        $fixture = $this->registerFixture();
        $select = \DB::select('marker')->from('alias_fixture');
        $arraySelect = \DB::select_array(['marker'])->from('alias_fixture');
        self::assertSame([], $fixture->queries);
        self::assertSame('fixture', $select->execute()->get('marker'));
        self::assertSame('fixture', $arraySelect->execute()->get('marker'));
        self::assertSame(['SELECT "marker" FROM "alias_fixture"', 'SELECT "marker" FROM "alias_fixture"'], $fixture->queries);
    }
    public function testMinimalCachedConsumerConfigDoesNotRequireReadonlyKey(): void
    {
        $fixture = $this->registerFixture();
        $query = \DB::query('SELECT marker FROM alias_fixture', \DB::SELECT)->use_read_replica();
        self::assertSame([], $fixture->queries);
        self::assertSame('fixture', $query->execute()->get('marker'));
    }
    public function testAliasedSqliteBuildersKeepExecutionTimeRoutingAndExplicitOverrides(): void
    {
        $alias = 'registry-primary-'.bin2hex(random_bytes(4));
        $replicaAlias = 'registry-replica-'.bin2hex(random_bytes(4));
        $replica = $this->sqlite($replicaAlias);
        $primary = $this->sqlite($alias, ['readonly' => [$replicaAlias], 'read_after_write' => 'sticky']);
        $this->seed($primary, 'primary');
        $this->seed($replica, 'replica');
        \Config::set('db.active', $alias);
        $queries = [\DB::select('marker')->from('alias_fixture'), \DB::select_array(['marker'])->from('alias_fixture'), \DB::query('SELECT marker FROM alias_fixture', \DB::SELECT)->use_read_replica($alias)];
        foreach ($queries as $query) self::assertSame('replica', $query->execute()->get('marker'));
        $primary->start_transaction();
        foreach ($queries as $query) self::assertSame('primary', $query->execute()->get('marker'));
        self::assertSame('replica', $queries[0]->execute($replica)->get('marker'));
        $primary->rollback_transaction();
        $primary->query(\DB::UPDATE, "UPDATE alias_fixture SET marker = 'changed'", false);
        foreach ($queries as $query) self::assertSame('changed', $query->execute()->get('marker'));
        $primary->reset_read_consistency();
        foreach ($queries as $query) self::assertSame('replica', $query->execute()->get('marker'));
        self::assertSame('changed', $queries[0]->set_connection($primary)->execute()->get('marker'));
    }
    public function testImplicitReadOptInCapturesTheLogicalActiveAliasBeforeItChanges(): void
    {
        $alias = 'registry-original-'.bin2hex(random_bytes(4));
        $otherAlias = 'registry-other-'.bin2hex(random_bytes(4));
        $original = $this->sqlite($alias);
        $other = $this->sqlite($otherAlias);
        $this->seed($original, 'original');
        $this->seed($other, 'other');
        \Config::set('db.active', $alias);
        $query = \DB::query('SELECT marker FROM alias_fixture', \DB::SELECT)->use_read_replica();
        \Config::set('db.active', $otherAlias);
        self::assertSame('original', $query->execute()->get('marker'));
    }
}

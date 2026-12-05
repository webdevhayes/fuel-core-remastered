<?php

namespace Fuel\Core\Tests\Remaster;

use Fuel\Core\Database_Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Two independent real connections with deliberately divergent temporary data. */
final class DatabaseReplicaIntegrationTest extends TestCase
{
	private array $originalConfig;
	private array $names = array();
	private Database_Connection $primary;
	private Database_Connection $replica;
	private array $connectionConfig;

	protected function setUp(): void
	{
		\Config::load('db', true);
		$this->originalConfig = \Config::get('db');
		if ( ! getenv('FUEL_TEST_MYSQL_DSN'))
		{
			$this->markTestSkipped('Set FUEL_TEST_MYSQL_DSN/USER/PASSWORD for two-connection integration tests.');
		}
	}

	protected function tearDown(): void
	{
		foreach ($this->names as $name)
		{
			if (isset(Database_Connection::$instances[$name]))
			{
				Database_Connection::$instances[$name]->disconnect();
				unset(Database_Connection::$instances[$name]);
			}
		}
		\Config::set('db', $this->originalConfig);
	}

	public static function drivers(): array
	{
		return array('PDO MySQL' => array('pdo'), 'MySQLi' => array('mysqli'));
	}

	private function connectPair(string $driver, $sticky = 'sticky'): void
	{
		$dsn = (string) getenv('FUEL_TEST_MYSQL_DSN');
		self::assertStringStartsWith('mysql:', $dsn);
		$options = array();
		foreach (explode(';', substr($dsn, 6)) as $option)
		{
			if (str_contains($option, '='))
			{
				[$name, $value] = explode('=', $option, 2);
				$options[$name] = $value;
			}
		}
		self::assertNotEmpty($options['dbname'] ?? null);
		$this->connectionConfig = array(
			'type' => $driver,
			'connection' => array(
				'dsn' => $dsn, 'hostname' => $options['host'] ?? '127.0.0.1', 'port' => (int) ($options['port'] ?? 3306),
				'database' => $options['dbname'], 'username' => (string) getenv('FUEL_TEST_MYSQL_USER'),
				'password' => (string) getenv('FUEL_TEST_MYSQL_PASSWORD'),
			),
			'identifier' => '`', 'charset' => 'utf8mb4', 'enable_cache' => true, 'read_after_write' => $sticky,
		);
		$this->names = array('replica-primary-'.bin2hex(random_bytes(5)), 'replica-secondary-'.bin2hex(random_bytes(5)));
		\Config::set('db.'.$this->names[1], $this->connectionConfig);
		$config = $this->connectionConfig;
		$config['readonly'] = array($this->names[1]);
		\Config::set('db.'.$this->names[0], $config);
		\Config::set('db.active', $this->names[0]);
		$this->primary = Database_Connection::instance($this->names[0]);
		$this->replica = Database_Connection::instance($this->names[1]);
		foreach (array(array($this->primary, 'primary'), array($this->replica, 'replica')) as [$db, $marker])
		{
			$db->query(0, 'CREATE TEMPORARY TABLE replica_consistency_fixture (value VARCHAR(32))', false);
			$db->query(\DB::INSERT, 'INSERT INTO replica_consistency_fixture VALUES ('.$db->quote($marker).')', false);
		}
		\DB::reset_read_consistency();
	}

	#[DataProvider('drivers')]
	public function testExecutionTimeRoutingAndNestedTransactionVisibility(string $driver): void
	{
		$this->connectPair($driver);
		$select = \DB::select('value')->from('replica_consistency_fixture');
		self::assertSame('replica', $select->execute()->get('value'));
		self::assertSame('primary', \DB::query('SELECT value FROM replica_consistency_fixture')->execute()->get('value'));
		\DB::start_transaction();
		self::assertSame('primary', $select->execute()->get('value'));
		\DB::start_transaction();
		\DB::update('replica_consistency_fixture')->set(array('value' => 'nested'))->execute();
		self::assertSame('nested', $select->execute()->get('value'));
		\DB::rollback_transaction(null, false);
		self::assertSame('primary', $select->execute()->get('value'));
		self::assertTrue($this->primary->in_transaction());
		\DB::commit_transaction();
		self::assertSame('primary', $select->execute()->get('value'));
		\DB::reset_read_consistency();
		self::assertSame('replica', $select->execute()->get('value'));
	}

	#[DataProvider('drivers')]
	public function testSuccessfulDirectAndRawWritesPinReads(string $driver): void
	{
		$this->connectPair($driver);
		$this->primary->query(\DB::UPDATE, "UPDATE replica_consistency_fixture SET value = 'direct-write'", false);
		self::assertSame('direct-write', \DB::select('value')->from('replica_consistency_fixture')->execute()->get('value'));
		\DB::reset_read_consistency();
		self::assertSame('replica', \DB::select('value')->from('replica_consistency_fixture')->execute()->get('value'));
		\DB::query("UPDATE replica_consistency_fixture SET value = 'raw-write'")->execute();
		self::assertSame('raw-write', \DB::select('value')->from('replica_consistency_fixture')->execute()->get('value'));
	}

	#[DataProvider('drivers')]
	public function testDefaultNonStickyPolicyRestoresReplicaAfterTransaction(string $driver): void
	{
		$this->connectPair($driver, false);
		\DB::start_transaction();
		\DB::update('replica_consistency_fixture')->set(array('value' => 'committed'))->execute();
		self::assertSame('committed', \DB::select('value')->from('replica_consistency_fixture')->execute()->get('value'));
		\DB::commit_transaction();
		self::assertSame('replica', \DB::select('value')->from('replica_consistency_fixture')->execute()->get('value'));
		self::assertSame($this->primary, \DB::instance());
	}

	#[DataProvider('drivers')]
	public function testBrokenReplicaIsNotUsedInsideTransactionOrAutomaticallyRetried(string $driver): void
	{
		$this->connectPair($driver, false);
		$this->replica->disconnect();
		unset(Database_Connection::$instances[$this->names[1]]);
		$config = $this->connectionConfig;
		// A guaranteed invalid database avoids timeouts while exercising a real
		// connection failure and preserving all actual service credentials.
		$missing = 'missing_replica_'.bin2hex(random_bytes(8));
		$config['connection']['database'] = $missing;
		$config['connection']['dsn'] = preg_replace('/dbname=[^;]+/', 'dbname='.$missing, $config['connection']['dsn']);
		\Config::set('db.'.$this->names[1], $config);
		$query = \DB::select('value')->from('replica_consistency_fixture');
		\DB::start_transaction();
		self::assertSame('primary', $query->execute()->get('value'));
		\DB::rollback_transaction();
		$this->expectException(\Database_Exception::class);
		$query->execute();
	}

	#[DataProvider('drivers')]
	public function testUnsupportedReturningFailsBeforeInsert(string $driver): void
	{
		$this->connectPair($driver, false);
		try
		{
			$this->primary->insert('replica_consistency_fixture')->set(array('value' => 'must-not-insert'))->returning('value')->execute();
			self::fail('Unsupported INSERT RETURNING must fail before execution.');
		}
		catch (\LogicException $e) {}
		self::assertSame(1, (int) $this->primary->count_records('replica_consistency_fixture'));
	}
}

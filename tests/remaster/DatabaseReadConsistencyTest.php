<?php

namespace Fuel\Core\Tests\Remaster;

use Fuel\Core\Database_Connection;
use PHPUnit\Framework\TestCase;

final class DatabaseReadConsistencyTest extends TestCase
{
	private array $config;
	private string $primaryName;
	private string $replicaName;
	private Database_Connection $primary;
	private Database_Connection $replica;

	protected function setUp(): void
	{
		\Config::load('db', true);
		$this->config = \Config::get('db');
		$this->primaryName = 'consistency-primary-'.bin2hex(random_bytes(5));
		$this->replicaName = 'consistency-replica-'.bin2hex(random_bytes(5));
		$config = array('type' => 'pdo', 'connection' => array('dsn' => 'sqlite::memory:'), 'identifier' => '"', 'charset' => null, 'read_after_write' => 'sticky');
		\Config::set('db.'.$this->replicaName, $config);
		$config['readonly'] = array($this->replicaName);
		\Config::set('db.'.$this->primaryName, $config);
		\Config::set('db.active', $this->primaryName);
		$this->primary = Database_Connection::instance($this->primaryName);
		$this->replica = Database_Connection::instance($this->replicaName);
	}

	protected function tearDown(): void
	{
		foreach (array($this->primaryName, $this->replicaName) as $name)
		{
			if (isset(Database_Connection::$instances[$name]))
			{
				Database_Connection::$instances[$name]->disconnect();
				unset(Database_Connection::$instances[$name]);
			}
		}
		\Config::set('db', $this->config);
	}

	private function seed(): void
	{
		foreach (array(array($this->primary, 'primary'), array($this->replica, 'replica')) as [$db, $marker])
		{
			$db->query(0, 'CREATE TABLE consistency_fixture (value VARCHAR(32))', false);
			$db->query(\DB::INSERT, 'INSERT INTO consistency_fixture (value) VALUES ('.$db->quote($marker).')', false);
		}
		\DB::reset_read_consistency();
	}

	public function testBuilderCreatedBeforeTransactionResolvesAtExecution(): void
	{
		$this->seed();
		$query = \DB::select('value')->from('consistency_fixture');
		self::assertSame('replica', $query->execute()->get('value'));
		self::assertTrue(\DB::start_transaction());
		self::assertSame('primary', $query->execute()->get('value'));
		self::assertSame($this->primary, Database_Connection::instance(null, null, false));
		self::assertTrue(\DB::rollback_transaction());
		self::assertSame('replica', $query->execute()->get('value'));
	}

	public function testNestedRollbackKeepsPrimaryUntilOutermostTransactionEnds(): void
	{
		$this->seed();
		\DB::start_transaction();
		\DB::start_transaction();
		self::assertTrue(\DB::rollback_transaction(null, false));
		self::assertTrue($this->primary->in_transaction());
		self::assertSame('primary', \DB::select('value')->from('consistency_fixture')->execute()->get('value'));
		self::assertTrue(\DB::commit_transaction());
		self::assertFalse($this->primary->in_transaction());
		self::assertSame('replica', \DB::select('value')->from('consistency_fixture')->execute()->get('value'));
	}

	public function testSuccessfulWritePinsUntilExplicitUnitOfWorkReset(): void
	{
		$this->seed();
		$query = \DB::select('value')->from('consistency_fixture');
		\DB::update('consistency_fixture')->set(array('value' => 'changed'))->execute();
		self::assertSame('changed', $query->execute()->get('value'));
		\DB::reset_read_consistency();
		self::assertSame('replica', $query->execute()->get('value'));
		self::assertSame($this->primary, \DB::instance());
	}

	public function testRollbackAfterWriteKeepsConservativeStickyPin(): void
	{
		$this->seed();
		\DB::start_transaction();
		\DB::update('consistency_fixture')->set(array('value' => 'rolled-back'))->execute();
		\DB::rollback_transaction();
		self::assertSame('primary', \DB::select('value')->from('consistency_fixture')->execute()->get('value'));
		\DB::reset_read_consistency();
		self::assertSame('replica', \DB::select('value')->from('consistency_fixture')->execute()->get('value'));
	}

	public function testResetInsideTransactionCannotUnpinIt(): void
	{
		$this->seed();
		\DB::start_transaction();
		$this->expectException(\LogicException::class);
		\DB::reset_read_consistency();
	}

	public function testExplicitConnectionObjectRemainsExplicit(): void
	{
		$this->seed();
		\DB::start_transaction();
		$query = \DB::select('value')->from('consistency_fixture');
		self::assertSame('replica', $query->execute($this->replica)->get('value'));
		self::assertSame('replica', $query->set_connection($this->replica)->execute()->get('value'));
	}

	public function testFailedWritesDoNotSetStickyPin(): void
	{
		$this->seed();
		try
		{
			\DB::update('missing_table')->set(array('value' => 'invalid'))->execute();
			self::fail('Expected a real engine error.');
		}
		catch (\Database_Exception $e) {}
		self::assertSame('replica', \DB::select('value')->from('consistency_fixture')->execute()->get('value'));
	}

	public function testUnavailableReplicaFailsWithoutSilentlyReplayingOnPrimary(): void
	{
		$this->seed();
		$this->replica->query(0, 'DROP TABLE consistency_fixture', false);
		$this->expectException(\Database_Exception::class);
		\DB::select('value')->from('consistency_fixture')->execute();
	}

	public function testPinnedPrimaryFailureDoesNotFallBackToReplica(): void
	{
		$this->seed();
		\DB::start_transaction();
		$this->primary->query(0, 'DROP TABLE consistency_fixture', false);
		$this->expectException(\Database_Exception::class);
		\DB::select('value')->from('consistency_fixture')->execute();
	}

	public function testTransactionBypassesApplicationQueryCache(): void
	{
		$this->seed();
		$query = \DB::select('value')->from('consistency_fixture')->cached(60, 'consistency-'.bin2hex(random_bytes(5)));
		self::assertSame('replica', $query->execute()->get('value'));
		\DB::start_transaction();
		self::assertSame('primary', $query->execute()->get('value'));
	}

	public function testRawQueriesKeepPrimaryDefaultAndCanOptIntoReadRouting(): void
	{
		$this->seed();
		self::assertSame('primary', \DB::query('SELECT value FROM consistency_fixture')->execute()->get('value'));
		$query = \DB::query('SELECT value FROM consistency_fixture', \DB::SELECT)->use_read_replica();
		self::assertSame('replica', $query->execute()->get('value'));
		\DB::start_transaction();
		self::assertSame('primary', $query->execute()->get('value'));
	}

	public function testRealCommitFailureRetainsTransactionStateUntilRollback(): void
	{
		$this->seed();
		$this->primary->query(0, 'PRAGMA foreign_keys = ON', false);
		$this->primary->query(0, 'CREATE TABLE consistency_parent (id INTEGER PRIMARY KEY)', false);
		$this->primary->query(0, 'CREATE TABLE consistency_child (id INTEGER REFERENCES consistency_parent(id) DEFERRABLE INITIALLY DEFERRED)', false);
		\DB::reset_read_consistency();
		\DB::start_transaction();
		$this->primary->query(\DB::INSERT, 'INSERT INTO consistency_child VALUES (9)', false);
		try
		{
			\DB::commit_transaction();
			self::fail('The real deferred foreign key violation must reject the commit.');
		}
		catch (\PDOException $e) {}
		self::assertTrue($this->primary->in_transaction());
		self::assertSame('primary', \DB::select('value')->from('consistency_fixture')->execute()->get('value'));
		self::assertTrue(\DB::rollback_transaction());
		self::assertFalse($this->primary->in_transaction());
		self::assertSame(0, (int) $this->primary->count_records('consistency_child'));
	}

	public function testDisconnectClearsTransactionState(): void
	{
		$this->seed();
		\DB::start_transaction();
		$this->primary->disconnect();
		self::assertFalse($this->primary->in_transaction());
		\DB::reset_read_consistency();
		self::assertSame('replica', \DB::select('value')->from('consistency_fixture')->execute()->get('value'));
	}
}

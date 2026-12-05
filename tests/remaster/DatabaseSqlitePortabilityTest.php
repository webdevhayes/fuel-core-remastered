<?php

namespace Fuel\Core\Tests\Remaster;

use Fuel\Core\Database_Connection;
use Fuel\Core\Database_SQLite_Connection;
use PHPUnit\Framework\TestCase;

final class DatabaseSqlitePortabilityTest extends TestCase
{
	private Database_Connection $db;
	private string $name;

	protected function setUp(): void
	{
		$this->name = 'portable-sqlite-'.bin2hex(random_bytes(5));
		$this->db = Database_Connection::instance($this->name, array(
			'type' => 'pdo', 'connection' => array('dsn' => 'sqlite::memory:'),
			'charset' => 'UTF-8', 'table_prefix' => 'prefix_',
		));
	}

	protected function tearDown(): void
	{
		$this->db->disconnect();
		unset(Database_Connection::$instances[$this->name]);
	}

	private function createTable(): void
	{
		$this->db->schema('create_table', array('items', array(
			'id' => array('type' => 'int', 'constraint' => 11, 'auto_increment' => true, 'unsigned' => true),
			'name' => array('type' => 'varchar', 'constraint' => 80),
			'optional' => array('type' => 'text', 'null' => true, 'default' => null),
		), array('id')));
	}

	public function testPdoDsnSelectsSqliteAndCreatesValidSchemaWithGeneratedIds(): void
	{
		self::assertInstanceOf(Database_SQLite_Connection::class, $this->db);
		$this->createTable();
		$result = $this->db->insert('items')->set(array('name' => 'one'))->execute();
		self::assertSame('1', (string) $result[0]);
		self::assertSame(1, $result[1]);
		self::assertSame(array('prefix_items'), $this->db->list_tables());
		self::assertSame(array(), $this->db->list_tables('missing%'));
		self::assertTrue($this->db->schema('table_exists', array('items')));
		self::assertFalse($this->db->schema('table_exists', array('missing')));
		$columns = $this->db->list_columns('items');
		self::assertFalse($columns['name']['null']);
		self::assertTrue($columns['optional']['null']);
		self::assertSame('PRI', $columns['id']['key']);
		self::assertSame(array('name'), array_keys($this->db->list_columns('items', 'na%')));
	}

	public function testLegacySqliteDriverRetainsItsOwnSchema(): void
	{
		$name = $this->name.'-explicit';
		$db = Database_Connection::instance($name, array('type' => 'sqlite', 'connection' => array('dsn' => 'sqlite::memory:')));
		try
		{
			$db->schema('create_table', array('fixture', array('id' => array('type' => 'integer')), array('id')));
			self::assertSame(array('fixture'), $db->list_tables());
		}
		finally
		{
			$db->disconnect();
			unset(Database_Connection::$instances[$name]);
		}
	}

	public function testSupportedSchemaChangesAndIndexOperationsExecute(): void
	{
		$this->createTable();
		$this->db->schema('create_index', array('items', array('name'), 'portable_name', 'unique'));
		$this->db->schema('drop_index', array('items', 'portable_name'));
		$this->db->schema('alter_fields', array('ADD', 'items', array('extra' => array('type' => 'text', 'null' => true))));
		self::assertTrue($this->db->schema('field_exists', array('items', array('id', 'extra'))));
		$this->db->schema('alter_fields', array('MODIFY', 'items', array('extra' => array('name' => 'renamed'))));
		$this->db->schema('alter_fields', array('DROP', 'items', array('renamed')));
		self::assertFalse($this->db->schema('field_exists', array('items', 'renamed')));
		$this->db->schema('rename_table', array('items', 'renamed_items'));
		self::assertSame(array('prefix_renamed_items'), $this->db->list_tables());
		$this->db->insert('renamed_items')->set(array('name' => 'one'))->execute();
		self::assertSame(1, $this->db->schema('truncate_table', array('renamed_items')));
		self::assertSame(0, (int) $this->db->count_records('renamed_items'));
		$this->db->schema('drop_table', array('renamed_items'));
		self::assertSame(array(), $this->db->list_tables());
	}

	public function testReturningKeepsInsertResultShapeAndCountsMultipleRows(): void
	{
		$this->createTable();
		$result = $this->db->insert('items', array('name'))->values(array('one'), array('two'))->returning('id')->execute();
		self::assertSame('1', (string) $result[0]);
		self::assertSame(2, $result[1]);
		self::assertSame(2, (int) $this->db->count_records('items'));
	}

	public function testUnsupportedAlterationFailsBeforeChangingData(): void
	{
		$this->createTable();
		try
		{
			$this->db->schema('alter_fields', array('MODIFY', 'items', array('name' => array('type' => 'integer'))));
			self::fail('Unsupported SQLite column type changes must fail explicitly.');
		}
		catch (\LogicException $e) {}
		self::assertSame('varchar', strtolower($this->db->list_columns('items')['name']['data_type']));
	}

	public function testUpdateOrDeleteLimitIsNeverSilentlyDropped(): void
	{
		$this->createTable();
		$this->db->insert('items', array('name'))->values(array('one'), array('two'))->execute();
		try
		{
			$this->db->delete('items')->limit(1)->execute();
			self::fail('SQLite does not guarantee DELETE LIMIT support.');
		}
		catch (\LogicException $e) {}
		self::assertSame(2, (int) $this->db->count_records('items'));
		try
		{
			$this->db->update('items')->set(array('name' => 'changed'))->limit(1)->execute();
			self::fail('SQLite does not guarantee UPDATE LIMIT support.');
		}
		catch (\LogicException $e) {}
		self::assertSame('one', $this->db->select(array('name'))->from('items')->order_by('id')->execute()->get('name'));
	}

	public function testMultiColumnAlterationRollsBackEarlierOperationsOnFailure(): void
	{
		$this->createTable();
		$this->db->start_transaction();
		try
		{
			$this->db->schema('alter_fields', array('ADD', 'items', array(
				'extra' => array('type' => 'text', 'null' => true),
				'name' => array('type' => 'text', 'null' => true),
			)));
			self::fail('Adding an existing column must fail.');
		}
		catch (\Database_Exception $e) {}
		self::assertTrue($this->db->in_transaction());
		self::assertFalse($this->db->schema('field_exists', array('items', 'extra')));
		self::assertTrue($this->db->commit_transaction());
	}

	public function testForeignKeyDefinitionAndUnsignedCheckAreEnforced(): void
	{
		$this->createTable();
		$this->db->query(0, 'PRAGMA foreign_keys = ON', false);
		$this->db->schema('create_table', array('children', array('parent_id' => array('type' => 'integer')), array(), true, false, null, array(array(
			'key' => 'parent_id', 'constraint' => 'portable_parent', 'reference' => array('table' => 'items', 'column' => 'id'),
		))));
		foreach (array("INSERT INTO prefix_items (id, name) VALUES (-1, 'negative')", 'INSERT INTO prefix_children VALUES (123)') as $sql)
		{
			try
			{
				$this->db->query(\DB::INSERT, $sql, false);
				self::fail('The engine must enforce portable constraints.');
			}
			catch (\Database_Exception $e)
			{
				self::assertStringContainsString('constraint', strtolower($e->getMessage()));
			}
		}
	}

	public function testIntegerPrimaryKeyMetadataDistinguishesTrueRowidAliases(): void
	{
		$this->db->query(0, 'CREATE TABLE prefix_composite (a INTEGER, b INTEGER, PRIMARY KEY (a, b))', false);
		$this->db->query(\DB::INSERT, 'INSERT INTO prefix_composite VALUES (NULL, 1)', false);
		foreach ($this->db->list_columns('composite') as $column)
		{
			self::assertSame('', $column['extra']);
			self::assertTrue($column['null']);
			self::assertSame('PRI', $column['key']);
		}
		$this->db->query(0, 'CREATE TABLE prefix_without_rowid (id INTEGER PRIMARY KEY) WITHOUT ROWID', false);
		$column = $this->db->list_columns('without_rowid')['id'];
		self::assertSame('', $column['extra']);
		self::assertFalse($column['null']);
		$this->db->query(0, 'CREATE TABLE prefix_descending (id INTEGER PRIMARY KEY DESC)', false);
		$this->db->query(\DB::INSERT, 'INSERT INTO prefix_descending VALUES (NULL)', false);
		$column = $this->db->list_columns('descending')['id'];
		self::assertSame('', $column['extra']);
		self::assertTrue($column['null']);
		$this->db->query(0, 'CREATE TABLE prefix_table_descending (id INTEGER, PRIMARY KEY (id DESC))', false);
		self::assertSame('auto_increment', $this->db->list_columns('table_descending')['id']['extra']);
	}

	public function testValidTableNameBeginningWithSqliteIsNotHidden(): void
	{
		$this->db->query(0, 'CREATE TABLE sqlitecustom (id INTEGER)', false);
		self::assertContains('sqlitecustom', $this->db->list_tables());
		self::assertSame(array('sqlitecustom'), $this->db->list_tables('sqlitecustom'));
	}
}

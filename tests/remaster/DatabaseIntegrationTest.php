<?php

namespace Fuel\Core\Tests\Remaster;

use Fuel\Core\Database_Connection;
use Database_Expression;
use Fuel\Core\Database_MySQLi_Cached;
use Fuel\Core\Database_MySQLi_Result;
use Fuel\Core\Database_Query_Builder_Join;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Requires an explicitly configured disposable MySQL/MariaDB test database.
 * Only a connection-local temporary table is created; no application tables
 * or persistent test data are changed.
 */
final class DatabaseIntegrationTest extends TestCase
{
	private ?Database_Connection $connection = null;
	private string $dsn;
	private string $username;
	private string $password;

	protected function setUp(): void
	{
		$dsn = getenv('FUEL_TEST_MYSQL_DSN');
		if ($dsn === false or $dsn === '')
		{
			$this->markTestSkipped('Set FUEL_TEST_MYSQL_DSN, FUEL_TEST_MYSQL_USER and FUEL_TEST_MYSQL_PASSWORD for database integration tests.');
		}
		if ( ! extension_loaded('mysqli') or ! extension_loaded('pdo_mysql'))
		{
			self::fail('Configured database integration tests require mysqli and pdo_mysql.');
		}
		self::assertStringStartsWith('mysql:', $dsn);
		$options = array();
		foreach (explode(';', substr($dsn, 6)) as $option)
		{
			if (strpos($option, '=') !== false)
			{
				list($key, $value) = explode('=', $option, 2);
				$options[trim($key)] = $value;
			}
		}
		self::assertNotEmpty($options['dbname'] ?? null, 'A dedicated test database must be named explicitly.');
		$this->dsn = $dsn;
		$this->username = (string) getenv('FUEL_TEST_MYSQL_USER');
		$this->password = (string) getenv('FUEL_TEST_MYSQL_PASSWORD');
		$this->connection = Database_Connection::instance('remaster-mysqli-'.bin2hex(random_bytes(6)), array(
			'type' => 'mysqli',
			'connection' => array(
				'hostname' => $options['host'] ?? '127.0.0.1',
				'port' => (int) ($options['port'] ?? 3306),
				'socket' => $options['unix_socket'] ?? '',
				'database' => $options['dbname'],
				'username' => $this->username,
				'password' => $this->password,
			),
			'identifier' => '`',
			'charset' => 'utf8mb4',
			'enable_cache' => false,
			'profiling' => false,
		));
		$this->connection->connect();
	}

	protected function tearDown(): void
	{
		if ($this->connection !== null)
		{
			$this->connection->disconnect();
		}
	}

	public static function selectQueries(): array
	{
		return array(
			'empty' => array('SELECT 1 AS id WHERE 1 = 0', array()),
			'one' => array('SELECT 1 AS id', array(array('id' => '1'))),
			'many' => array('SELECT 1 AS id UNION ALL SELECT 2 UNION ALL SELECT 3', array(array('id' => '1'), array('id' => '2'), array('id' => '3'))),
		);
	}

	#[DataProvider('selectQueries')]
	public function testUnbufferedAndCachedResultsAgree(string $sql, array $expected): void
	{
		$stream = $this->connection->query(\DB::SELECT, $sql, false, false);
		self::assertInstanceOf(Database_MySQLi_Result::class, $stream);
		self::assertSame($expected, $stream->as_array());
		self::assertSame(count($expected), count($stream));

		// The exhausted stream is still referenced: EOF must release its cursor.
		$cached = $this->connection->query(\DB::SELECT, $sql, false, true);
		self::assertInstanceOf(Database_MySQLi_Cached::class, $cached);
		self::assertSame($expected, $cached->as_array());
		self::assertSame($expected, $cached->as_array());
	}

	public function testCountBeforeIterationPreservesLegacyDatabaseCallers(): void
	{
		$result = $this->connection->query(\DB::SELECT, 'SELECT 1 AS id UNION ALL SELECT 2', false, false);
		self::assertSame(2, count($result));
		self::assertSame(array(array('id' => '1'), array('id' => '2')), $result->as_array());
		self::assertSame(array(array('id' => '1'), array('id' => '2')), iterator_to_array($result));
		self::assertSame('7', $this->connection->query(\DB::SELECT, 'SELECT 7 AS id', false, true)->get('id'));
	}

	public function testCountAfterPartialIterationKeepsTheCurrentAndRemainingRows(): void
	{
		$result = $this->connection->query(\DB::SELECT, 'SELECT 1 AS id UNION ALL SELECT 2 UNION ALL SELECT 3', false, false);
		$result->rewind();
		$result->next();
		self::assertSame('2', $result->get('id'));
		self::assertSame(3, count($result));
		self::assertSame('2', $result->get('id'));
		self::assertSame(array(array('id' => '2'), array('id' => '3')), $result->as_array());
	}

	public function testClosingAfterEarlyExitMakesTheConnectionReusable(): void
	{
		$result = $this->connection->query(\DB::SELECT, 'SELECT 1 AS id UNION ALL SELECT 2 UNION ALL SELECT 3', false, false);
		foreach ($result as $row)
		{
			self::assertSame(array('id' => '1'), $row);
			break;
		}
		$result->close();
		$result->close();
		self::assertSame('7', $this->connection->query(\DB::SELECT, 'SELECT 7 AS id', false, true)->get('id'));
	}

	public function testDestructionAfterEarlyExitMakesTheConnectionReusable(): void
	{
		$result = $this->connection->query(\DB::SELECT, 'SELECT 1 AS id UNION ALL SELECT 2', false, false);
		$result->rewind();
		unset($result);
		self::assertSame('7', $this->connection->query(\DB::SELECT, 'SELECT 7 AS id', false, true)->get('id'));
	}

	public function testCustomHydrationAndConstructorFailuresReleaseTheCursor(): void
	{
		$result = $this->connection->query(\DB::SELECT, "SELECT 1 AS id, 'first' AS name", DatabaseIntegrationRowFixture::class, false);
		$rows = $result->as_array();
		self::assertInstanceOf(DatabaseIntegrationRowFixture::class, $rows[0]);
		self::assertSame('first', $rows[0]->name);

		$result = $this->connection->query(\DB::SELECT, 'SELECT 1 AS id UNION ALL SELECT 2', DatabaseFailingHydrationFixture::class, false);
		try
		{
			$result->next();
			self::fail('A hydration failure must propagate.');
		}
		catch (\RuntimeException $e)
		{
			self::assertSame('fixture hydration failure', $e->getMessage());
		}
		self::assertSame('7', $this->connection->query(\DB::SELECT, 'SELECT 7 AS id', false, true)->get('id'));
	}

	public function testJoinExpressionsExecuteWithIndexHintsAndNestedParentheses(): void
	{
		$this->connection->query(0, 'CREATE TEMPORARY TABLE remaster_join_fixture (id INT PRIMARY KEY)', false);
		$this->connection->query(\DB::INSERT, 'INSERT INTO remaster_join_fixture (id) VALUES (1), (2)', false);

		$join = new Database_Query_Builder_Join(new Database_Expression('remaster_join_fixture FORCE INDEX(PRIMARY)'), 'INNER');
		$join->on('remaster_join_fixture.id', '=', 'selected.id');
		$sql = 'SELECT selected.id FROM (SELECT 1 AS id) AS selected '.$join->compile($this->connection);
		self::assertSame(array(array('id' => '1')), $this->connection->query(\DB::SELECT, $sql, false, false)->as_array());

		foreach (array(
			'SELECT id FROM remaster_join_fixture WHERE id IN (1, 2)',
			'(SELECT id FROM remaster_join_fixture WHERE id IN (1, 2))',
			'(SELECT COALESCE(MAX(id), 0) AS id FROM remaster_join_fixture)',
		) as $expression)
		{
			$join = new Database_Query_Builder_Join(array(new Database_Expression($expression), 'nested'), 'INNER');
			$join->on('nested.id', '=', 'selected.id');
			$sql = 'SELECT selected.id FROM (SELECT 2 AS id) AS selected '.$join->compile($this->connection);
			self::assertSame(array(array('id' => '2')), $this->connection->query(\DB::SELECT, $sql, false, false)->as_array());
		}
	}

	public function testOutputFilterFailureMakesTheConnectionReusable(): void
	{
		$result = $this->connection->query(\DB::SELECT, 'SELECT 1 AS id UNION ALL SELECT 2', false, false);
		$result->sanitize();
		$error = new \RuntimeException('fixture output filter failure');
		$filters = \Config::get('security.output_filter');
		\Config::set('security.output_filter', array(static function ($value) use ($error) { throw $error; }));
		try
		{
			try
			{
				$result->next();
				self::fail('The output filter failure must propagate.');
			}
			catch (\RuntimeException $e)
			{
				self::assertSame($error, $e);
				self::assertFalse($result->valid());
			}
		}
		finally
		{
			\Config::set('security.output_filter', $filters);
		}
		self::assertSame('7', $this->connection->query(\DB::SELECT, 'SELECT 7 AS id', false, true)->get('id'));
	}

	public function testPdoQuotingRoundTripsSpecialAndNumericStrings(): void
	{
		$connection = Database_Connection::instance('remaster-pdo-'.bin2hex(random_bytes(6)), array(
			'type' => 'pdo',
			'connection' => array('dsn' => $this->dsn, 'username' => $this->username, 'password' => $this->password),
			'identifier' => '`',
			'charset' => 'utf8mb4',
			'profiling' => false,
		));
		try
		{
			foreach (array('', '0', '00123', '1e9', "quote' and slash\\", "nul\0byte", 'unicode ☃') as $value)
			{
				$sql = 'SELECT '.$connection->quote($value).' AS value';
				self::assertSame($value, $connection->query(\DB::SELECT, $sql, false, true)->get('value'));
			}
		}
		finally
		{
			$connection->disconnect();
		}
	}

	public function testPdoCurrentAndForwardIterationKeepTheFirstRow(): void
	{
		$name = 'remaster-pdo-result-'.bin2hex(random_bytes(6));
		$connection = Database_Connection::instance($name, array(
			'type' => 'pdo',
			'connection' => array('dsn' => $this->dsn, 'username' => $this->username, 'password' => $this->password),
			'identifier' => '`', 'charset' => 'utf8mb4', 'enable_cache' => false,
		));
		try
		{
			$result = $connection->query(\DB::SELECT, 'SELECT 1 AS id UNION ALL SELECT 2', false);
			self::assertSame(1, (int) $result->current()['id']);
			self::assertSame(array(1, 2), array_map('intval', array_column(iterator_to_array($result), 'id')));
			self::assertSame(2, count($result));
			self::assertSame(7, (int) $connection->query(\DB::SELECT, 'SELECT 7 AS id', false)->current()['id']);
		}
		finally
		{
			$connection->disconnect();
			unset(Database_Connection::$instances[$name]);
		}
	}
}

final class DatabaseIntegrationRowFixture
{
	public string $id;
	public string $name;
}

final class DatabaseFailingHydrationFixture
{
	public string $id;

	public function __construct()
	{
		throw new \RuntimeException('fixture hydration failure');
	}
}

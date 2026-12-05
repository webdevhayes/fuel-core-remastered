<?php

namespace Fuel\Core\Tests\Remaster;

use Fuel\Core\Database_Exception;
use Fuel\Core\Database_MySQLi_Cached;
use Fuel\Core\Database_MySQLi_Result;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DatabaseMysqliResultTest extends TestCase
{
	public static function rowSets(): array
	{
		return array(
			'empty' => array(array()),
			'one' => array(array(array('id' => '1', 'name' => 'first'))),
			'many' => array(array(
				array('id' => '1', 'name' => 'first'),
				array('id' => '2', 'name' => 'second'),
				array('id' => '3', 'name' => 'last'),
			)),
		);
	}

	#[DataProvider('rowSets')]
	public function testStreamingYieldsEveryRowAndReleasesTheCursor(array $rows): void
	{
		$native = new DatabaseNativeResultFixture($rows);
		$result = new Database_MySQLi_Result($native, 'SELECT fixture', false);

		self::assertSame(0, $native->fetches);
		self::assertSame($rows, iterator_to_array($result));
		self::assertSame(count($rows), count($result));
		self::assertFalse($result->valid());
		self::assertSame(count($rows) + 1, $native->fetches);
		self::assertSame(1, $native->frees);
		$result->next();
		$result->close();
		self::assertSame(1, $native->frees);
	}

	public function testStreamingDoesNotReadAheadOrSkipTheInspectedFirstRow(): void
	{
		$native = new DatabaseNativeResultFixture(array(array('id' => '1'), array('id' => '2')));
		$result = new Database_MySQLi_Result($native, 'SELECT fixture', false);

		self::assertSame('1', $result->get('id'));
		self::assertSame(1, $native->fetches);
		$result->rewind();
		self::assertSame(0, $result->key());
		self::assertSame(array('id' => '1'), $result->current());
		self::assertSame(1, $native->fetches);
		$result->next();
		self::assertSame(1, $result->key());
		self::assertSame(array('id' => '2'), $result->current());
		self::assertSame(2, $native->fetches);
		$result->close();
	}

	public function testCountMaterializesWithoutLosingRowsAndAllowsFullRewind(): void
	{
		$rows = array(array('id' => '1'), array('id' => '2'), array('id' => '3'));
		$native = new DatabaseNativeResultFixture($rows);
		$result = new Database_MySQLi_Result($native, 'SELECT fixture', false);

		self::assertSame(3, count($result));
		self::assertSame(-1, $result->key());
		self::assertSame(4, $native->fetches);
		self::assertSame(1, $native->frees);
		self::assertSame($rows, iterator_to_array($result));
		self::assertSame($rows, iterator_to_array($result));
		self::assertSame(3, count($result));
		self::assertSame(4, $native->fetches);
	}

	public function testCountWhileOnTheFirstRowPreservesThatRow(): void
	{
		$rows = array(array('id' => '1'), array('id' => '2'));
		$result = new Database_MySQLi_Result(new DatabaseNativeResultFixture($rows), 'SELECT fixture', false);
		$result->rewind();

		self::assertSame(2, count($result));
		self::assertSame(0, $result->key());
		self::assertSame($rows[0], $result->current());
		self::assertSame($rows, iterator_to_array($result));
	}

	public function testCountAfterAdvancingIncludesEarlierRowsButOnlyRetainsRemainingRows(): void
	{
		$rows = array(array('id' => '1'), array('id' => '2'), array('id' => '3'));
		$native = new DatabaseNativeResultFixture($rows);
		$result = new Database_MySQLi_Result($native, 'SELECT fixture', false);
		$result->rewind();
		$result->next();

		self::assertSame(3, count($result));
		self::assertSame(1, $result->key());
		self::assertSame($rows[1], $result->current());
		self::assertSame(array_slice($rows, 1), $result->as_array());
		self::assertSame(3, count($result));
		self::assertSame(1, $native->frees);

		$this->expectException(Database_Exception::class);
		$this->expectExceptionMessage('Cannot rewind an unbuffered');
		$result->rewind();
	}

	public function testRewindAfterPassingAnUnbufferedRowFailsClearly(): void
	{
		$result = new Database_MySQLi_Result(
			new DatabaseNativeResultFixture(array(array('id' => '1'), array('id' => '2'))),
			'SELECT fixture',
			false
		);
		$result->rewind();
		$result->next();

		$this->expectException(Database_Exception::class);
		$this->expectExceptionMessage('Cannot rewind an unbuffered');
		$result->rewind();
	}

	public function testCachedExplicitlyConsumesTheRemainingRowsAndIsRepeatable(): void
	{
		$rows = array(array('id' => '1'), array('id' => '2'), array('id' => '3'));
		$native = new DatabaseNativeResultFixture($rows);
		$result = new Database_MySQLi_Result($native, 'SELECT fixture', false);
		$result->rewind();
		$result->next();

		$cached = $result->cached();
		self::assertInstanceOf(Database_MySQLi_Cached::class, $cached);
		self::assertSame(2, count($cached));
		self::assertSame(array_slice($rows, 1), $cached->as_array());
		self::assertSame(array_slice($rows, 1), $cached->as_array());
		self::assertSame(3, count($result));
		self::assertFalse($result->valid());
		self::assertSame(1, $native->frees);
	}

	public static function rowModes(): array
	{
		return array('arrays' => array(false), 'objects' => array(true), 'custom objects' => array(DatabaseHydratedRowFixture::class));
	}

	#[DataProvider('rowModes')]
	public function testArrayProjectionSupportsEachHydrationMode($mode): void
	{
		$native = new DatabaseNativeResultFixture(array(
			array('id' => '1', 'name' => 'first'),
			array('id' => '2', 'name' => 'last'),
		));
		$result = new Database_MySQLi_Result($native, 'SELECT fixture', $mode);

		self::assertSame(array(1 => 'first', 2 => 'last'), $result->as_array('id', 'name'));
		self::assertSame(1, $native->frees);
		self::assertSame(2, count($result));
	}

	public function testCustomObjectsAreHydratedAsTheRequestedClass(): void
	{
		$result = new Database_MySQLi_Result(
			new DatabaseNativeResultFixture(array(array('id' => '1', 'name' => 'first'))),
			'SELECT fixture',
			DatabaseHydratedRowFixture::class
		);
		$rows = $result->as_array();
		self::assertInstanceOf(DatabaseHydratedRowFixture::class, $rows[0]);
		self::assertSame('first', $rows[0]->name);
	}

	public function testClosingEarlyReleasesExactlyOnceWithoutReadingAhead(): void
	{
		$native = new DatabaseNativeResultFixture(array(array('id' => '1'), array('id' => '2')));
		$result = new Database_MySQLi_Result($native, 'SELECT fixture', false);
		$result->rewind();
		$result->close();
		$result->close();
		self::assertSame(1, $native->fetches);
		self::assertSame(1, $native->frees);
		self::assertFalse($result->valid());
		self::assertNull($result->next());
		unset($result);
		self::assertSame(1, $native->frees);
	}

	public function testDestructionReleasesAnUnconsumedNativeCursor(): void
	{
		$native = new DatabaseNativeResultFixture(array(array('id' => '1')));
		$result = new Database_MySQLi_Result($native, 'SELECT fixture', false);
		unset($result);
		self::assertSame(0, $native->fetches);
		self::assertSame(1, $native->frees);
	}

	public function testCountDoesNotInventATotalAfterEarlyClose(): void
	{
		$result = new Database_MySQLi_Result(new DatabaseNativeResultFixture(array(array('id' => '1'))), 'SELECT fixture', false);
		$result->close();
		$this->expectException(Database_Exception::class);
		$this->expectExceptionMessage('closed before all rows were fetched');
		count($result);
	}

	public function testFailedFetchIsNotReportedAsSuccessfulEndOfResults(): void
	{
		$native = new DatabaseNativeResultFixture(array(false));
		$result = new Database_MySQLi_Result($native, 'SELECT fixture', false);
		try
		{
			$result->next();
			self::fail('A failed fetch must throw.');
		}
		catch (Database_Exception $e)
		{
			self::assertStringContainsString('Failed to fetch', $e->getMessage());
			self::assertSame(1, $native->frees);
			self::assertFalse($result->valid());
		}
	}

	public function testThrownFetchErrorIsPreservedAndTheCursorIsReleased(): void
	{
		$error = new \RuntimeException('fixture fetch failure');
		$native = new DatabaseNativeResultFixture(array($error));
		$result = new Database_MySQLi_Result($native, 'SELECT fixture', false);
		try
		{
			$result->next();
			self::fail('A thrown fetch error must propagate.');
		}
		catch (\RuntimeException $e)
		{
			self::assertSame($error, $e);
			self::assertSame(1, $native->frees);
			self::assertFalse($result->valid());
		}
	}

	public function testOutputFilterFailureClosesTheCursorAndPreservesTheError(): void
	{
		$error = new \RuntimeException('fixture output filter failure');
		$native = new DatabaseNativeResultFixture(array(array('id' => '1'), array('id' => '2')));
		$result = new Database_MySQLi_Result($native, 'SELECT fixture', false);
		$result->sanitize();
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
				self::assertSame(1, $native->frees);
				self::assertFalse($result->valid());
				$result->close();
				self::assertSame(1, $native->frees);
			}
		}
		finally
		{
			\Config::set('security.output_filter', $filters);
		}
	}
}

/** A forward-only driver double: the native row count is unknown before EOF. */
final class DatabaseNativeResultFixture
{
	public int $num_rows = 0;
	public int $fetches = 0;
	public int $frees = 0;
	private array $rows;
	private int $offset = 0;

	public function __construct(array $rows)
	{
		$this->rows = $rows;
	}

	public function fetch_assoc()
	{
		if ($this->frees !== 0)
		{
			throw new \LogicException('A released cursor cannot be fetched again.');
		}
		++$this->fetches;
		$row = $this->rows[$this->offset++] ?? null;
		if ($row instanceof \Throwable)
		{
			throw $row;
		}
		return $row;
	}

	public function fetch_object(string $class = \stdClass::class)
	{
		$row = $this->fetch_assoc();
		if ($row === null or $row === false)
		{
			return $row;
		}
		$object = new $class();
		foreach ($row as $key => $value)
		{
			$object->$key = $value;
		}
		return $object;
	}

	public function fetch_array($mode)
	{
		return $this->fetch_assoc();
	}

	public function free(): void
	{
		++$this->frees;
	}
}

final class DatabaseHydratedRowFixture
{
	public string $id;
	public string $name;
}

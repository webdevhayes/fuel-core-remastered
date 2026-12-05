<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DatabasePdoResultTest extends TestCase
{
	private \Database_Connection $db;
	private string $name;

	protected function setUp(): void
	{
		$this->name = 'pdo-result-'.bin2hex(random_bytes(5));
		$this->db = \Database_Connection::instance($this->name, array(
			'type' => 'pdo', 'connection' => array('dsn' => 'sqlite::memory:'), 'enable_cache' => false,
		));
		$this->db->query(0, 'CREATE TABLE items (id INTEGER, name TEXT)', false);
		$this->db->query(\DB::INSERT, "INSERT INTO items VALUES (1, 'first'), (2, 'second'), (3, 'last')", false);
	}

	protected function tearDown(): void
	{
		$this->db->disconnect();
		unset(\Database_Connection::$instances[$this->name]);
	}

	private function rows($mode = false): \Database_PDO_Result
	{
		return $this->db->query(\DB::SELECT, 'SELECT id, name FROM items ORDER BY id', $mode);
	}

	public function testCurrentLoadsFirstRowWithoutSkippingItDuringIteration(): void
	{
		$result = $this->rows();
		self::assertSame(array('id' => 1, 'name' => 'first'), $result->current());
		self::assertSame(0, $result->key());
		self::assertSame('first', $result->get('name'));
		self::assertSame(array(1, 2, 3), array_column(iterator_to_array($result), 'id'));
		self::assertSame(3, count($result));
		self::assertNull($result->current());
		self::assertFalse($result->valid());
	}

	public function testSqliteZeroRowCountDoesNotHideRowsOrInventAnEmptyResult(): void
	{
		$result = $this->rows();
		self::assertSame(array(1, 2, 3), $result->as_array(null, 'id'));
		$empty = $this->db->query(\DB::SELECT, 'SELECT * FROM items WHERE 1 = 0', false);
		self::assertNull($empty->current());
		self::assertSame(array(), iterator_to_array($empty));
		self::assertSame(0, count($empty));
	}

	public function testCountingMaterializesAndAllowsRepeatableIteration(): void
	{
		$result = $this->rows();
		self::assertSame(3, count($result));
		self::assertSame(array(1, 2, 3), array_column(iterator_to_array($result), 'id'));
		self::assertSame(array(1, 2, 3), array_column(iterator_to_array($result), 'id'));
		self::assertSame(3, count($result));
	}

	public function testCachingIncludesCurrentRowAndRetainsUnescapedData(): void
	{
		$this->db->query(\DB::UPDATE, "UPDATE items SET name = '<tag>' WHERE id = 1", false);
		$result = $this->rows()->sanitize();
		self::assertSame('&lt;tag&gt;', $result->current()['name']);
		$cached = $result->cached();
		self::assertInstanceOf(\Database_PDO_Cached::class, $cached);
		self::assertSame('&lt;tag&gt;', $cached->current()['name']);
		self::assertSame(array(1, 2, 3), $cached->as_array(null, 'id'));
		self::assertSame('<tag>', $cached->unsanitize()->current()['name']);
	}

	public function testCountingPartwayPreservesRemainingRowsAndRejectsFalseRewind(): void
	{
		$result = $this->rows();
		$result->current();
		$result->next();
		self::assertSame(3, count($result));
		self::assertSame(2, $result->current()['id']);
		self::assertSame(array(2, 3), $result->as_array(null, 'id'));
		$this->expectException(\Database_Exception::class);
		$result->rewind();
	}

	public static function objectModes(): array
	{
		return array(array(true, \stdClass::class), array(PdoHydratedRow::class, PdoHydratedRow::class));
	}

	#[DataProvider('objectModes')]
	public function testObjectHydrationAndProjection($mode, string $class): void
	{
		$result = $this->rows($mode);
		self::assertInstanceOf($class, $result->current());
		self::assertSame(array(1 => 'first', 2 => 'second', 3 => 'last'), $result->as_array('id', 'name'));
	}

	public function testClosingEarlyReleasesTheCursorAndDoesNotInventATotal(): void
	{
		$result = $this->rows();
		$result->current();
		$result->close();
		$result->close();
		self::assertNull($result->current());
		self::assertFalse($result->valid());
		self::assertSame(3, (int) $this->db->count_records('items'));
		$this->expectException(\Database_Exception::class);
		count($result);
	}
}

final class PdoHydratedRow
{
	public $id;
	public $name;
}

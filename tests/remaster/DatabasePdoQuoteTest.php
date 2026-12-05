<?php

namespace Fuel\Core\Tests\Remaster;

use Fuel\Core\Database_Exception;
use Fuel\Core\Database_PDO_Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DatabasePdoQuoteTest extends TestCase
{
	public static function unquotableValues(): array
	{
		return array(
			'ordinary string' => array('secret application value'),
			'quote and backslash' => array("\\'; DROP TABLE fixture; --"),
			'empty string' => array(''),
			'zero string' => array('0'),
			'leading zeroes' => array('00123'),
			'numeric string' => array('123.45'),
			'exponent string' => array('1e9'),
		);
	}

	#[DataProvider('unquotableValues')]
	public function testUnsupportedQuoteFailsClosedForAllStrings(string $value): void
	{
		$native = new DatabaseQuoteFixture(false);
		$connection = new DatabasePdoConnectionFixture($native);
		try
		{
			$connection->quote($value);
			self::fail('Unsupported quoting must not generate SQL.');
		}
		catch (Database_Exception $e)
		{
			self::assertSame('The PDO driver cannot quote values safely. Use a driver that supports PDO::quote().', $e->getMessage());
			self::assertSame(array($value), $native->values);
		}
	}

	public function testSuccessfulDriverQuotingIsReturnedUnchanged(): void
	{
		$native = new DatabaseQuoteFixture("'driver-specific escaped value'");
		$connection = new DatabasePdoConnectionFixture($native);
		self::assertSame("'driver-specific escaped value'", $connection->quote('original value'));
		self::assertSame(array('original value'), $native->values);
	}

	public function testPrimitiveValuesKeepTheirExistingSqlRepresentation(): void
	{
		$native = new DatabaseQuoteFixture(false);
		$connection = new DatabasePdoConnectionFixture($native);
		self::assertSame(123, $connection->quote(123));
		self::assertSame(1.25, $connection->quote(1.25));
		self::assertSame('null', $connection->quote(null));
		self::assertSame("'1'", $connection->quote(true));
		self::assertSame("'0'", $connection->quote(false));
		self::assertSame(array(), $native->values);
	}

	public function testDriverExceptionsAreNotReplacedWithAQuotingFallback(): void
	{
		$error = new \PDOException('fixture driver failure');
		$connection = new DatabasePdoConnectionFixture(new DatabaseQuoteFixture($error));
		try
		{
			$connection->quote('value');
			self::fail('The driver exception must propagate.');
		}
		catch (\PDOException $e)
		{
			self::assertSame($error, $e);
		}
	}
}

final class DatabasePdoConnectionFixture extends Database_PDO_Connection
{
	public function __construct($native)
	{
		$this->_connection = $native;
	}
}

final class DatabaseQuoteFixture
{
	public array $values = array();
	private $result;

	public function __construct($result)
	{
		$this->result = $result;
	}

	public function quote($value)
	{
		$this->values[] = $value;
		if ($this->result instanceof \Throwable)
		{
			throw $this->result;
		}
		return $this->result;
	}
}

<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RedisProtocolTest extends TestCase
{
	public static function malformed(): array
	{
		return array_map(static fn ($frame) => array($frame), array(
			":not-a-number\r\n", "*bad\r\n", "$-2\r\n\r\n", "\$bogus\r\n\r\n",
			"*1.5\r\n", ":9223372036854775808\r\n", ":-9223372036854775809\r\n",
			"$9223372036854775808\r\n", "*-2\r\n", ":\r\n", ": 1\r\n",
			"$3\r\na", "$1\r\naXX", "+incomplete",
		));
	}

	#[DataProvider('malformed')]
	public function testMalformedOrTruncatedFramesThrow(string $frame): void
	{
		$client = new RedisProtocolProbe($frame);
		$this->expectException(\RedisException::class);
		$client->parse();
	}

	public function testValidBoundaryAndEmptyRepliesKeepTheirMeaning(): void
	{
		foreach (array(
			array(':'.PHP_INT_MAX."\r\n", PHP_INT_MAX), array(':'.PHP_INT_MIN."\r\n", PHP_INT_MIN),
			array("$0\r\n\r\n", ''), array("$-1\r\n", null), array("*0\r\n", array()),
			array(":+001\r\n", 1), array("+ a value \r\n", ' a value '),
		) as [$frame, $expected])
		{
			self::assertSame($expected, (new RedisProtocolProbe($frame))->parse());
		}
	}
}

final class RedisProtocolProbe extends \Redis_Db
{
	public function __construct(string $frame)
	{
		$this->connection = fopen('php://memory', 'r+');
		fwrite($this->connection, $frame); rewind($this->connection);
	}
	public function parse(): mixed { return $this->readResponse(); }
}

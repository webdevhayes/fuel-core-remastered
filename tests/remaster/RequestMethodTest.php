<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestMethodTest extends TestCase
{
	private function driver(): \Fuel\Core\Request_Driver
	{
		return new class('https://example.test/', array()) extends \Fuel\Core\Request_Driver {
			public function execute(array $additional_params = array())
			{
				return $this;
			}
		};
	}

	public function testMethodsNormalizeWithoutRestrictingExtensionTokens(): void
	{
		$driver = $this->driver();
		self::assertSame($driver, $driver->set_method('patch'));
		self::assertSame('PATCH', $driver->get_method());
		$driver->set_method('m-search');
		self::assertSame('M-SEARCH', $driver->get_method());
	}

	#[DataProvider('invalidMethods')]
	public function testInvalidMethodsAreRejectedWithoutChangingThePreviousMethod($method, $exception): void
	{
		$driver = $this->driver()->set_method('GET');
		try
		{
			$driver->set_method($method);
			self::fail('An invalid method must be rejected.');
		}
		catch (\TypeError | \InvalidArgumentException $error)
		{
			self::assertInstanceOf($exception, $error);
			self::assertSame('GET', $driver->get_method());
		}
	}

	public static function invalidMethods(): array
	{
		return array(
			'null' => array(null, \TypeError::class),
			'array' => array(array(), \TypeError::class),
			'integer' => array(123, \TypeError::class),
			'empty' => array('', \InvalidArgumentException::class),
			'space' => array('GET POST', \InvalidArgumentException::class),
			'line break' => array("GET\r\nX-Test: yes", \InvalidArgumentException::class),
		);
	}
}

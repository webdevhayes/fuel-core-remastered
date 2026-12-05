<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

final class BootstrapTest extends TestCase
{
	public function testCoreAliasesAndApplicationClassesUseTheRealAutoloader(): void
	{
		self::assertSame('Fuel\\Core\\Arr', (new \ReflectionClass(\Arr::class))->getName());
		self::assertSame('Fuel\\Core\\Database_Result', (new \ReflectionClass(\Database_Result::class))->getName());
		self::assertSame('fixture application', \Remaster_Fixture::application_value());
		self::assertSame('hello', \Remaster_Fixture::lower('HELLO'));
		self::assertSame('https://example.test/', \Config::get('base_url'));
	}
}

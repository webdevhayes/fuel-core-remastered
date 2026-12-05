<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class InputCompatibilityTest extends TestCase
{
	private array $server;

	protected function setUp(): void
	{
		$this->server = $_SERVER;
	}

	protected function tearDown(): void
	{
		$_SERVER = $this->server;
	}

	public function testServerDistinguishesNoArgumentsFromExplicitNull(): void
	{
		$_SERVER = array('HTTP_HOST' => 'example.test', '' => 'empty key');
		self::assertSame($_SERVER, \Input::server());
		self::assertSame('example.test', \Input::server('http_host'));
		self::assertSame('empty key', \Input::server(null, 'fallback'));
		unset($_SERVER['']);
		self::assertSame('fallback', \Input::server(null, 'fallback'));
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testHeadersDistinguishNoArgumentsFromExplicitNull(): void
	{
		$_SERVER = array('HTTP_X_REMASTER' => 'present');
		self::assertSame(array('X-Remaster' => 'present'), \Input::headers());
		self::assertSame('present', \Input::headers('x-remaster'));
		self::assertSame('fallback', \Input::headers(null, 'fallback'));
	}

	#[DataProvider('invalidIndices')]
	public function testServerRejectsUnsupportedIndexTypes($value): void
	{
		$this->expectException(\TypeError::class);
		\Input::server($value);
	}

	#[DataProvider('invalidIndices')]
	public function testHeadersRejectUnsupportedIndexTypesEvenWhenNoHeadersExist($value): void
	{
		$_SERVER = array();
		$this->expectException(\TypeError::class);
		\Input::headers($value);
	}

	public static function invalidIndices(): array
	{
		return array('array' => array(array()), 'integer' => array(1), 'boolean' => array(false));
	}

	public function testAjaxDetectionAlreadyHandlesMissingAndMixedCaseHeaders(): void
	{
		$_SERVER = array();
		self::assertFalse(\Input::is_ajax());
		$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
		self::assertTrue(\Input::is_ajax());
		$_SERVER['HTTP_X_REQUESTED_WITH'] = 'other';
		self::assertFalse(\Input::is_ajax());
	}
}

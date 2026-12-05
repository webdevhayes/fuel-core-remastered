<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImagePresetTest extends TestCase
{
	private function driver(array $presets, array $actions = array()): PresetTestDriver
	{
		return new PresetTestDriver(array('driver' => 'test', 'debug' => false,
			'quality' => 80, 'actions' => $actions, 'presets' => $presets));
	}

	public function testNestedLookupAndLiteralDotKeyPrecedence(): void
	{
		$driver = $this->driver(array('catalog' => array('small' => array('actions' => array(array('record', 'nested'))))));
		self::assertSame($driver, $driver->preset('catalog.small'));
		self::assertSame(array(array('nested', 80)), $driver->recorded);
		$driver = $this->driver(array(
			'catalog.small' => array('actions' => array(array('record', 'literal'))),
			'catalog' => array('small' => array('actions' => array(array('record', 'nested')))),
		));
		$driver->preset('catalog.small');
		self::assertSame(array(array('literal', 80)), $driver->recorded);
	}

	public function testEmptyPresetsKeepExistingActionsAndNumericNamesWork(): void
	{
		$driver = $this->driver(array('empty' => array(), 'nested' => array('empty' => array()), 0 => array()), array(array('record', 'inherited')));
		foreach (array('empty', 'nested.empty', '0', 0) as $name)
		{
			self::assertSame($driver, $driver->preset($name));
		}
		self::assertCount(4, $driver->recorded);
		self::assertSame(array('inherited', 80), $driver->recorded[0]);
	}

	#[DataProvider('invalidNames')]
	public function testInvalidNameDoesNotReturnTheWholeMap($name): void
	{
		$driver = $this->driver(array('actions' => array(array('record', 'must not run'))));
		$this->expectException(\InvalidArgumentException::class);
		try { $driver->preset($name); }
		finally { self::assertSame(array(), $driver->recorded); }
	}

	public static function invalidNames(): array
	{
		return array(array(null), array(''), array(false), array(1.2), array(array()), array(new \stdClass()));
	}

	#[DataProvider('invalidValues')]
	public function testSelectedPresetMustBeAnArray($value): void
	{
		$driver = $this->driver(array('invalid' => $value));
		$this->expectException(\InvalidArgumentException::class);
		$driver->preset('invalid');
	}

	public static function invalidValues(): array
	{
		return array(array(null), array(false), array(0), array('preset'), array(new \stdClass()));
	}

	public function testMissingPresetHasExplicitFailure(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->driver(array())->preset('missing.child');
	}

	public function testPresetTemporarilyOverridesConfigurationAndSupportsArguments(): void
	{
		$driver = $this->driver(array('small' => array('quality' => 50, 'actions' => array(array('record', 'size-$1-$2')))));
		$before = $driver->configuration();
		$driver->preset('small', 100, 200);
		self::assertSame(array(array('size-100-200', 50)), $driver->recorded);
		self::assertSame($before, $driver->configuration());
	}

	#[DataProvider('throwingActions')]
	public function testConfigurationIsRestoredAfterAnyActionFailure($action, $expected): void
	{
		$driver = $this->driver(array('bad' => array('quality' => 20, 'actions' => array(array($action)))));
		$before = $driver->configuration();
		try { $driver->preset('bad'); self::fail('Expected action failure'); }
		catch (\Throwable $error) { self::assertInstanceOf($expected, $error); }
		self::assertSame($before, $driver->configuration());
	}

	public static function throwingActions(): array
	{
		return array(array('throwException', \RuntimeException::class), array('throwError', \TypeError::class));
	}
}

final class PresetTestDriver extends \Fuel\Core\Image_Driver
{
	public $recorded = array();
	public function configuration() { return $this->config; }
	public function record($value) { $this->recorded[] = array($value, $this->config['quality']); return $this; }
	public function throwException() { throw new \RuntimeException('synthetic image action failure'); }
	public function throwError() { throw new \TypeError('synthetic image action failure'); }
	protected function _grayscale() {}
	public function sizes($filename = null) { return array(10, 10); }
	protected function add_background() {}
}

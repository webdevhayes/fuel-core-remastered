<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

final class CacheHandlerTest extends TestCase
{
	private array $configuration;

	protected function setUp(): void
	{
		$this->configuration = \Config::get('cache');
	}

	protected function tearDown(): void
	{
		\Config::set('cache', $this->configuration);
	}

	public function testExplicitHandlerWinsOverAutomaticStringDetection(): void
	{
		$cache = $this->cache();
		$cache->load_fixture(null, 'a string');
		$handler = $cache->get_content_handler('json');
		self::assertInstanceOf(\Cache_Handler_Json::class, $handler);
		self::assertSame('a string', $handler->readable($handler->writable('a string')));
	}

	public function testExplicitHandlerWinsOverConfiguredAutomaticHandler(): void
	{
		\Config::set('cache.array_handler', 'json');
		$cache = $this->cache();
		$cache->load_fixture(null, array('answer' => 42));
		self::assertInstanceOf(\Cache_Handler_Serialized::class, $cache->get_content_handler('serialized'));
	}

	public function testLoadedFormatCannotBeChangedByHandlerArgument(): void
	{
		$cache = $this->cache();
		$cache->load_fixture('json', 'a{"answer":42}');
		self::assertInstanceOf(\Cache_Handler_Json::class, $cache->get_content_handler('serialized'));
		self::assertSame(array('answer' => 42), $cache->get_contents());
	}

	public function testAlreadyResolvedHandlerIsPreserved(): void
	{
		$cache = $this->cache();
		$cache->load_fixture(null, 'example');
		$handler = $cache->get_content_handler('json');
		self::assertSame($handler, $cache->get_content_handler('serialized'));
	}

	public function testAutomaticHandlersStillRoundTripStringsArraysAndFalse(): void
	{
		foreach (array('value', array('nested' => array(0, false, '0')), false, 0) as $value)
		{
			$cache = $this->cache();
			$cache->set_contents($value);
			self::assertSame($value, $cache->get_contents());
		}
	}

	public function testExplicitSetContentsHandlerRoundTripsAndCanBeReplaced(): void
	{
		$cache = $this->cache();
		$cache->set_contents(array('format' => 'json'), 'json');
		self::assertSame(array('format' => 'json'), $cache->get_contents());
		$cache->set_contents('plain text', 'string');
		self::assertSame('plain text', $cache->get_contents());
		self::assertInstanceOf(\Cache_Handler_String::class, $cache->get_content_handler());
	}

	public function testAutomaticConfigurationIsStillUsedWithoutAnExplicitHandler(): void
	{
		\Config::set('cache.array_handler', 'json');
		$cache = $this->cache();
		$cache->set_contents(array('value' => false));
		self::assertInstanceOf(\Cache_Handler_Json::class, $cache->get_content_handler());
		self::assertSame(array('value' => false), $cache->get_contents());
	}

	private function cache(): CacheHandlerFixture
	{
		return new CacheHandlerFixture('handler', array('expiration' => null));
	}
}

/** A storage-independent fixture for the content-handler contract. */
final class CacheHandlerFixture extends \Fuel\Core\Cache_Storage_Driver
{
	public function load_fixture($handler, $contents): void
	{
		$this->content_handler = $handler;
		$this->contents = $contents;
		$this->handler_object = null;
	}

	protected function _get() { return false; }
	protected function _set() { return true; }
	public function delete() { $this->reset(); }
	public function delete_all($section) { return true; }
	public function check_dependencies(array $dependencies) { return true; }
}

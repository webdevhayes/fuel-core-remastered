<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

/**
 * Every operation uses a real Memcached service. No test falls back to files.
 * The forwarding client provides deterministic overlap points while retaining
 * the actual server's add/set/get behavior. Each test uses isolated namespaces.
 */
final class CacheMemcachedTest extends TestCase
{
	private CacheMemcachedClient $client;
	private mixed $previousClient = false;
	private string $namespace;
	private array $configuration;
	private array $oldConfiguration;
	private array $cleanupKeys = array();

	protected function setUp(): void
	{
		$host = getenv('FUEL_TEST_MEMCACHED_HOST');
		if ($host === false or $host === '')
		{
			self::markTestSkipped('Set FUEL_TEST_MEMCACHED_HOST to explicitly enable real Memcached tests.');
		}
		if ( ! extension_loaded('memcached'))
		{
			self::fail('Configured Memcached integration tests require ext-memcached.');
		}
		$port = (int) (getenv('FUEL_TEST_MEMCACHED_PORT') ?: 11211);
		$backend = new \Memcached();
		$backend->addServer($host, $port);
		$probe = 'fuel-remaster-probe-'.bin2hex(random_bytes(12));
		self::assertTrue($backend->set($probe, 'connected', 30), 'Configured Memcached service must be reachable.');
		self::assertSame('connected', $backend->get($probe));
		$backend->delete($probe);

		$this->namespace = 'fuel-remaster-test-'.bin2hex(random_bytes(12));
		$this->configuration = array(
			'driver' => 'memcached',
			'expiration' => 60,
			'memcached' => array(
				'cache_id' => $this->namespace,
				'servers' => array(array('host' => $host, 'port' => $port, 'weight' => 100)),
			),
		);
		$this->oldConfiguration = \Config::get('cache');
		\Config::set('cache', array_merge($this->oldConfiguration, $this->configuration));
		$this->client = new CacheMemcachedClient($backend);
		$this->previousClient = CacheMemcachedProbe::replace_client($this->client);
	}

	protected function tearDown(): void
	{
		if ( ! isset($this->client))
		{
			return;
		}
		$this->client->before = null;
		$this->client->after = null;
		// Delete only exact keys this test wrote. Never flush a shared backend.
		foreach (array_unique(array_merge($this->client->writtenKeys, $this->cleanupKeys)) as $key)
		{
			$this->client->backend->delete($key);
		}
		CacheMemcachedProbe::replace_client($this->previousClient);
		\Config::set('cache', $this->oldConfiguration);
	}

	public function testPublicApiExplicitlyUsesMemcachedAndRoundTripsValues(): void
	{
		$cache = \Cache::forge('root', $this->configuration);
		self::assertInstanceOf(\Fuel\Core\Cache_Storage_Memcached::class, $cache);
		self::assertNotInstanceOf(\Fuel\Core\Cache_Storage_File::class, $cache);
		foreach (array('hello', array('nested' => array(0, false, '0')), false, 0) as $value)
		{
			$cache->set($value);
			self::assertSame($value, \Cache::forge('root', $this->configuration)->get());
		}
	}

	public function testSectionClearIncludesDescendantsButNotNamesWithTheSamePrefix(): void
	{
		$values = array('users', 'users.one', 'users.admin.two', 'users.admin.deep.three', 'users2.one', 'root');
		foreach ($values as $identifier)
		{
			$this->cache($identifier)->set($identifier);
		}
		$result = \Cache::delete_all('users', 'memcached');
		foreach (array('users.one', 'users.admin.two', 'users.admin.deep.three') as $identifier)
		{
			$this->assertMissing($this->cache($identifier));
		}
		foreach (array('users', 'users2.one', 'root') as $identifier)
		{
			self::assertSame($identifier, $this->cache($identifier)->get());
		}
		self::assertTrue($result);
	}

	public function testNullClearIsScopedToItsNamespaceAndNeverFlushesTheServer(): void
	{
		$root = $this->cache('root');
		$child = $this->cache('child.item');
		$other = $this->cache('child.item', $this->namespace.'.other');
		$externalKey = $this->namespace.':external';
		$this->cleanupKeys[] = $externalKey;
		self::assertTrue($this->client->backend->set($externalKey, 'unrelated backend client', 60));
		$root->set('root');
		$child->set('child');
		$other->set('other');
		self::assertTrue($root->delete_all(null));
		$this->assertMissing($root);
		$this->assertMissing($child);
		self::assertSame('other', $other->get());
		self::assertSame('unrelated backend client', $this->client->backend->get($externalKey));
	}

	public function testNestedSectionClearPreservesItsParentAndSiblingSections(): void
	{
		foreach (array('users.one', 'users.admin.one', 'users.admin.deep.one', 'users.other.one') as $identifier)
		{
			$this->cache($identifier)->set($identifier);
		}
		$this->cache('unused')->delete_all('users.admin');
		$this->assertMissing($this->cache('users.admin.one'));
		$this->assertMissing($this->cache('users.admin.deep.one'));
		self::assertSame('users.one', $this->cache('users.one')->get());
		self::assertSame('users.other.one', $this->cache('users.other.one')->get());
	}

	public function testDotSectionsRemainLiteralWithoutPathNormalization(): void
	{
		$this->cache('users..one')->set('empty segment');
		$this->cache('users.one')->set('ordinary segment');
		$this->cache('unused')->delete_all('users.');
		$this->assertMissing($this->cache('users..one'));
		self::assertSame('ordinary segment', $this->cache('users.one')->get());
	}

	public function testZeroSectionsDoNotMeanClearEverything(): void
	{
		foreach (array(0, '0') as $section)
		{
			$this->cache('0.item')->set('zero child');
			$this->cache('0')->set('zero root item');
			$this->cache('other.item')->set('other');
			$result = $this->cache('unused')->delete_all($section);
			$this->assertMissing($this->cache('0.item'));
			self::assertSame('zero root item', $this->cache('0')->get());
			self::assertSame('other', $this->cache('other.item')->get());
			self::assertTrue($result);
		}
	}

	public function testEmptyAndSlashSectionsAreRejectedWithoutClearingValues(): void
	{
		$cache = $this->cache('users.one');
		$cache->set('keep');
		foreach (array('', 'users/admin') as $section)
		{
			try
			{
				$cache->delete_all($section);
				self::fail('Invalid sections must not silently clear a namespace.');
			}
			catch (\FuelException $e)
			{
				self::assertSame('keep', $cache->get());
			}
		}
	}

	public function testFalseSectionIsNotTreatedAsANamespaceClear(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->cache('unused')->delete_all(false);
	}

	public function testDottedNamespaceAndSectionNamesCannotAliasEachOther(): void
	{
		$section = $this->cache('b.item', $this->namespace);
		$namespace = $this->cache('item', $this->namespace.'.b');
		$section->set('section');
		$namespace->set('namespace');
		self::assertSame('section', $section->get());
		self::assertSame('namespace', $namespace->get());
		$section->delete_all('b');
		$this->assertMissing($section);
		self::assertSame('namespace', $namespace->get());
	}

	public function testZeroCacheIdIsDistinctFromDefaultCacheId(): void
	{
		// Inspect encoding without creating metadata in well-known namespaces.
		$zero = $this->cache($this->namespace, '0');
		$default = $this->cache($this->namespace, 'fuel');
		self::assertSame('0', $zero->namespace_id());
		self::assertNotSame($zero->generation_key(null), $default->generation_key(null));
	}

	public function testClearingAnUnknownSectionDoesNotTouchExistingValues(): void
	{
		$cache = $this->cache('known.item');
		$cache->set('known');
		self::assertTrue($cache->delete_all('unknown'));
		self::assertSame('known', $cache->get());
	}

	public function testLostSectionMetadataCannotResurrectSurvivingValues(): void
	{
		$cache = $this->cache('users.admin.one');
		$other = $this->cache('other.one');
		$cache->set('old');
		$other->set('other');
		$oldKey = $cache->value_key();
		self::assertTrue($this->client->backend->delete($cache->generation_key('users')));
		$this->assertMissing($cache);
		self::assertIsString($this->client->backend->get($oldKey), 'The old payload still exists, so eviction coverage is meaningful.');
		self::assertSame('other', $other->get());
		$cache->set('new');
		self::assertSame('new', $cache->get());
		self::assertNotSame($oldKey, $cache->value_key());
	}

	public function testNamespaceClearWorksEvenWhenRootMetadataWasEvicted(): void
	{
		$cache = $this->cache('users.one');
		$cache->set('old');
		$oldKey = $cache->value_key();
		self::assertTrue($this->client->backend->delete($cache->generation_key(null)));
		self::assertTrue($cache->delete_all(null));
		$this->assertMissing($cache);
		self::assertIsString($this->client->backend->get($oldKey));
	}

	public function testLostRootMetadataCreatesAColdNamespaceWithoutRevivingOldValues(): void
	{
		$cache = $this->cache('users.one');
		$cache->set('old');
		$oldKey = $cache->value_key();
		self::assertTrue($this->client->backend->delete($cache->generation_key(null)));
		$this->assertMissing($cache);
		self::assertIsString($this->client->backend->get($oldKey));
		$cache->set('new');
		self::assertSame('new', $cache->get());
	}

	public function testConcurrentFirstWritersKeepBothItemsAndUseTheWinningTokens(): void
	{
		$first = $this->cache('shared.first');
		$second = $this->cache('shared.second');
		$interleaved = false;
		$this->client->after = function ($method) use ($second, &$interleaved) {
			if ($method === 'getMulti')
			{
				$this->client->after = null;
				$second->set('second writer');
				$interleaved = true;
			}
		};
		$first->set('first writer');
		self::assertTrue($interleaved);
		self::assertSame('first writer', $first->get());
		self::assertSame('second writer', $second->get());
	}

	public function testAWriteCrossingSectionClearCannotRepublishItsOldGeneration(): void
	{
		$cache = $this->cache('users.deep.one');
		$cache->set('before');
		$key = $cache->value_key();
		$interleaved = false;
		$this->client->before = function ($method, $arguments) use ($cache, $key, &$interleaved) {
			if ($method === 'set' and $arguments[0] === $key)
			{
				$this->client->before = null;
				$cache->delete_all('users');
				$interleaved = true;
			}
		};
		$cache->set('overlapping write');
		self::assertTrue($interleaved);
		$this->assertMissing($cache);
		$cache->set('after clear');
		self::assertSame('after clear', $cache->get());
	}

	public function testAReadCrossingNamespaceClearRejectsTheOldPayload(): void
	{
		$cache = $this->cache('users.one');
		$cache->set('before');
		$key = $cache->value_key();
		$interleaved = false;
		$this->client->after = function ($method, $arguments) use ($cache, $key, &$interleaved) {
			if ($method === 'get' and $arguments[0] === $key)
			{
				$this->client->after = null;
				$cache->delete_all(null);
				$interleaved = true;
			}
		};
		$this->assertMissing($cache);
		self::assertTrue($interleaved);
	}

	public function testItemDeleteDoesNotInvalidateItsSiblings(): void
	{
		$one = $this->cache('users.one');
		$two = $this->cache('users.two');
		$one->set('one');
		$two->set('two');
		$one->delete();
		$one->delete();
		$this->assertMissing($one);
		self::assertSame('two', $two->get());
	}

	public function testConfiguredExpirationAndLongMemcachedTtlRemainReadable(): void
	{
		$cache = $this->cache('expiration');
		$cache->set('configured ttl');
		self::assertSame('configured ttl', $cache->get());
		self::assertGreaterThan(0, $cache->get_expiration());
		self::assertLessThanOrEqual(60, $cache->get_expiration());
		$cache->set('long ttl', 2592100);
		self::assertSame('long ttl', $cache->get());
		self::assertGreaterThan(2592000, $cache->get_expiration());
	}

	public function testServerExpirationStillExpiresAnItem(): void
	{
		$cache = $this->cache('expiration');
		$cache->set('short ttl', 1);
		self::assertSame('short ttl', $cache->get());
		sleep(2);
		$this->assertMissing($cache);
	}

	public function testDependenciesRetainTheirSerializedIdentifiersAndObserveInvalidation(): void
	{
		$dependency = $this->cache('source.one');
		$cache = $this->cache('report.one');
		$dependency->set('source');
		$cache->set(array('report' => 1), 60, array('source.one'));
		self::assertSame(array('report' => 1), $cache->get());
		self::assertSame(array('source.one'), $cache->get_dependencies());
		$dependency->delete_all('source');
		$this->expectException(\CacheExpiredException::class);
		$cache->get();
	}

	public function testExpiredReadCannotDeleteAReplacementInANewGeneration(): void
	{
		$this->assertExpiredReadPreservesReplacement(true);
	}

	public function testExpiredReadCannotDeleteAReplacementInTheSameGeneration(): void
	{
		$this->assertExpiredReadPreservesReplacement(false);
	}

	public function testExpiryCleanupDoesNotDeleteAWriteFollowingItsSuccessfulCas(): void
	{
		$old = $this->cache('reports.one');
		$fresh = $this->cache('reports.one');
		$old->set('old', 60, array('missing.source'));
		$interleaved = false;
		$this->client->after = function ($method) use ($fresh, &$interleaved) {
			if ($method === 'cas')
			{
				$this->client->after = null;
				$fresh->set('fresh');
				$interleaved = true;
			}
		};
		try
		{
			$old->get();
			self::fail('The old report has a missing dependency.');
		}
		catch (\CacheExpiredException $e)
		{
			self::assertTrue($interleaved);
			self::assertSame('fresh', $fresh->get());
		}
	}

	public function testExplicitDeleteStillDeletesTheCurrentVersionAfterAnEarlierRead(): void
	{
		$old = $this->cache('reports.one');
		$fresh = $this->cache('reports.one');
		$old->set('old');
		self::assertSame('old', $old->get());
		$old->delete_all('reports');
		$fresh->set('fresh');
		$old->delete();
		$this->assertMissing($fresh);
	}

	public function testReloadingAnotherFormatOnTheSameObjectUsesItsStoredHandler(): void
	{
		$cache = $this->cache('format');
		$cache->set('plain');
		self::assertSame('plain', $cache->get());
		$this->cache('format')->set(array('array' => true));
		self::assertSame(array('array' => true), $cache->get());
	}

	public function testLongNamespaceAndIdentifiersUseBoundedBackendKeys(): void
	{
		$cache = $this->cache(str_repeat('long', 100).'.item', $this->namespace.str_repeat('.long', 100));
		$cache->set('long name');
		self::assertSame('long name', $cache->get());
		self::assertLessThanOrEqual(250, strlen($cache->value_key()));
		self::assertLessThanOrEqual(250, strlen($cache->generation_key(str_repeat('long', 100))));
	}

	public function testSameSecondDependencyWritesAndRecreationExpireDependents(): void
	{
		foreach (array('replace', 'delete', 'section') as $operation)
		{
			$source = $this->cache('source.one'); $report = $this->cache('report');
			$source->set('same'); $report->set('derived', null, array('source.one'));
			self::assertSame('derived', $report->get());
			if ($operation === 'delete') $source->delete();
			if ($operation === 'section') $source->delete_all('source');
			$source->set('same');
			self::assertSame(1700000000, $source->get_created());
			self::assertSame(1700000000, $report->get_created());
			$this->assertMissing($report);
		}
	}

	public function testNonpositiveDurationsDoNotExpire(): void
	{
		foreach (array(null, 0, -1, -60) as $ttl)
		{
			$cache = $this->cache('nonpositive'); $cache->set('value', $ttl);
			self::assertSame('value', $cache->get()); self::assertNull($cache->get_expiration());
		}
	}

	public function testExpirationBeyondBackendTimestampRangeFailsExplicitly(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->cache('too-long')->set('value', 4294967296);
	}

	private function cache(string $identifier, ?string $namespace = null): CacheMemcachedProbe
	{
		$config = $this->configuration;
		$config['memcached']['cache_id'] = $namespace ?? $this->namespace;
		return new CacheMemcachedProbe($identifier, $config);
	}

	private function assertExpiredReadPreservesReplacement(bool $rotateGeneration): void
	{
		$source = $this->cache('sources.one');
		$old = $this->cache('reports.one');
		$fresh = $this->cache('reports.one');
		$source->set('source');
		$old->set('old', 60, array('sources.one'));
		$source->delete();
		$metadataReads = 0;
		$interleaved = false;
		$this->client->after = function ($method) use ($fresh, $rotateGeneration, &$metadataReads, &$interleaved) {
			if ($method === 'getMulti' and ++$metadataReads === 2)
			{
				// The old payload and its final generation check have completed.
				// Replace it before dependency validation/automatic expiry cleanup.
				$this->client->after = null;
				$rotateGeneration and $fresh->delete_all('reports');
				$fresh->set('fresh');
				$interleaved = true;
			}
		};
		try
		{
			$old->get();
			self::fail('The old report has a missing dependency.');
		}
		catch (\CacheExpiredException $e)
		{
			self::assertTrue($interleaved);
			self::assertSame('fresh', $fresh->get());
		}
	}

	private function assertMissing(\Fuel\Core\Cache_Storage_Memcached $cache): void
	{
		try
		{
			$cache->get();
			self::fail('The invalidated or expired entry must be a cache miss.');
		}
		catch (\CacheNotFoundException $e)
		{
			self::assertInstanceOf(\CacheNotFoundException::class, $e);
		}
	}
}

final class CacheMemcachedProbe extends \Fuel\Core\Cache_Storage_Memcached
{
	public static function replace_client($client)
	{
		$previous = static::$memcached;
		static::$memcached = $client;
		return $previous;
	}

	public function generation_key(?string $section): string { return $this->_generation_key($section); }
	public function value_key(): string { return $this->_get_key(); }
	public function namespace_id(): string { return $this->config['cache_id']; }
	protected function _set() { $this->created = 1700000000; return parent::_set(); }
}

/** Forward all real operations; callbacks let tests schedule overlapping calls. */
final class CacheMemcachedClient
{
	public $before = null;
	public $after = null;
	public array $writtenKeys = array();

	public function __construct(public \Memcached $backend) {}

	public function __call(string $method, array $arguments): mixed
	{
		if ($this->before !== null)
		{
			($this->before)($method, $arguments);
		}
		$result = $this->backend->$method(...$arguments);
		if (($method === 'set' or $method === 'add') and $result === true)
		{
			$this->writtenKeys[] = $arguments[0];
		}
		if ($this->after !== null)
		{
			($this->after)($method, $arguments, $result);
		}
		return $result;
	}
}

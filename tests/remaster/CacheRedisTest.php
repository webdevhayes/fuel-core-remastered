<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

/** Real RESP connection; forwarding hooks schedule deterministic command overlaps. */
final class CacheRedisTest extends TestCase
{
	private string $namespace;
	private array $configuration;
	private CacheRedisClient $client;
	private array $oldConfiguration;

	protected function setUp(): void
	{
		$host = getenv('FUEL_TEST_REDIS_HOST');
		if ($host === false or $host === '')
		{
			self::markTestSkipped('Set FUEL_TEST_REDIS_HOST to explicitly enable real Redis tests.');
		}
		$this->oldConfiguration = \Config::get('cache');
		$name = 'remaster-'.bin2hex(random_bytes(8));
		\Config::load('db', true);
		\Config::set('db.redis.'.$name, array('hostname' => $host, 'port' => (int) (getenv('FUEL_TEST_REDIS_PORT') ?: 6379), 'timeout' => 2, 'database' => 0));
		$backend = \Redis_Db::forge($name);
		self::assertSame('PONG', $backend->ping());
		$this->client = new CacheRedisClient($backend);
		$this->namespace = 'fuel-remaster-redis-'.bin2hex(random_bytes(12));
		$this->configuration = array('driver' => 'redis', 'expiration' => 60, 'redis' => array('database' => $name, 'cache_id' => $this->namespace));
		\Config::set('cache', array_merge($this->oldConfiguration, $this->configuration));
	}

	protected function tearDown(): void
	{
		if ( ! isset($this->client)) return;
		$this->client->before = $this->client->after = null;
		// Only exact keys observed in this test are deleted, never KEYS/SCAN/FLUSH.
		foreach (array_keys($this->client->keys) as $key) $this->client->backend->del($key);
		\Config::set('cache', $this->oldConfiguration);
	}

	private function cache(string $identifier, ?string $namespace = null): CacheRedisProbe
	{
		$config = $this->configuration;
		$config['redis']['cache_id'] = $namespace ?? $this->namespace;
		$cache = new CacheRedisProbe($identifier, $config);
		$cache->use_client($this->client);
		return $cache;
	}

	private function missing(\Fuel\Core\Cache_Storage_Driver $cache): void
	{
		try { $cache->get(); self::fail('Entry must be invalidated.'); }
		catch (\CacheNotFoundException $e) { self::assertInstanceOf(\CacheNotFoundException::class, $e); }
	}

	public function testPublicApiSelectsRedisAndZeroSectionIsNotWholeNamespace(): void
	{
		// Use the actual public factory/connection, not the forwarding probe.
		foreach (array('0.item', '0', 'other.item') as $id) \Cache::set($id, $id);
		self::assertInstanceOf(\Fuel\Core\Cache_Storage_Redis::class, \Cache::forge('0.item'));
		\Cache::delete_all('0', 'redis');
		$this->missing(\Cache::forge('0.item'));
		self::assertSame('0', \Cache::get('0'));
		self::assertSame('other.item', \Cache::get('other.item'));
		foreach (array('0', 'other.item') as $id) \Cache::delete($id);
		// The isolated Redis test service is disposable; production cleanup never flushes it.
	}

	public function testDifferentConfiguredDatabasesUseDifferentConnections(): void
	{
		$first = \Cache::forge('database', $this->configuration);
		$first->set('first database');
		$name = $this->configuration['redis']['database'];
		$secondName = $name.'-second';
		$db = \Config::get('db.redis.'.$name);
		$db['database'] = 1;
		\Config::set('db.redis.'.$secondName, $db);
		\Redis_Db::forge($secondName);
		$config = $this->configuration;
		$config['redis']['database'] = $secondName;
		$second = \Cache::forge('database', $config);
		$second->set('second database');
		self::assertSame('first database', $first->get());
		self::assertSame('second database', $second->get());
		$first->delete(); $second->delete();
	}

	public function testRoundTripsAndHandlerChanges(): void
	{
		$cache = $this->cache('root');
		foreach (array('text', array('zero' => 0, 'false' => false), false, 0) as $value)
		{
			$this->cache('root')->set($value);
			self::assertSame($value, $cache->get());
		}
	}

	public function testNamespaceAndSubtreeIsolation(): void
	{
		foreach (array('users', 'users.one', 'users.admin.two', 'users.admin.deep.three', 'users2.one', 'other') as $id) $this->cache($id)->set($id);
		$otherNamespace = $this->cache('users.admin.two', $this->namespace.'.other');
		$otherNamespace->set('other namespace');
		self::assertTrue($this->cache('unused')->delete_all('users'));
		foreach (array('users.one', 'users.admin.two', 'users.admin.deep.three') as $id) $this->missing($this->cache($id));
		foreach (array('users', 'users2.one', 'other') as $id) self::assertSame($id, $this->cache($id)->get());
		self::assertSame('other namespace', $otherNamespace->get());
		self::assertTrue($this->cache('unused')->delete_all(null));
		$this->missing($this->cache('other'));
		self::assertSame('other namespace', $otherNamespace->get());
	}

	public function testNestedAndEmptySegmentSections(): void
	{
		foreach (array('users.one', 'users..one', 'users.admin.one', 'users.admin.deep.one') as $id) $this->cache($id)->set($id);
		$this->cache('unused')->delete_all('users.admin');
		$this->missing($this->cache('users.admin.deep.one'));
		$this->missing($this->cache('users.admin.one'));
		self::assertSame('users.one', $this->cache('users.one')->get());
		self::assertSame('users..one', $this->cache('users..one')->get());
		$this->cache('unused')->delete_all('users.');
		$this->missing($this->cache('users..one'));
		self::assertSame('users.one', $this->cache('users.one')->get());
	}

	public function testInvalidSectionsCannotClearNamespace(): void
	{
		$cache = $this->cache('keep'); $cache->set('value');
		foreach (array('', false, array(), 'users/admin') as $section)
		{
			try { $cache->delete_all($section); self::fail('Invalid section must throw.'); }
			catch (\FuelException | \InvalidArgumentException $e) { self::assertSame('value', $cache->get()); }
		}
	}

	public function testMetadataEvictionCannotResurrectSurvivingPayload(): void
	{
		foreach (array(null, 'users', 'users.admin') as $section)
		{
			$cache = $this->cache('users.admin.one'); $cache->set('old');
			$key = $cache->value_key();
			$this->client->backend->del($cache->generation_key($section));
			$this->missing($cache);
			self::assertIsString($this->client->backend->get($key));
			$cache->set('new'); self::assertSame('new', $cache->get());
			self::assertNotSame($key, $cache->value_key());
		}
	}

	public function testClearBetweenSnapshotAndWriteCannotRepublishData(): void
	{
		$cache = $this->cache('users.one'); $cache->set('old');
		$interleaved = false;
		$this->client->after = function ($method, $args) use ($cache, &$interleaved) {
			if ($method === 'eval' && str_contains($args[0], 'local values'))
			{
				$this->client->after = null; $cache->delete_all('users'); $interleaved = true;
			}
		};
		$cache->set('overlapping');
		self::assertTrue($interleaved); $this->missing($cache);
	}

	public function testClearBetweenSnapshotAndReadRejectsOldPayload(): void
	{
		$cache = $this->cache('users.one'); $cache->set('old');
		$interleaved = false;
		$this->client->after = function ($method, $args) use ($cache, &$interleaved) {
			if ($method === 'eval' && str_contains($args[0], 'local values'))
			{
				$this->client->after = null; $cache->delete_all(null); $interleaved = true;
			}
		};
		$this->missing($cache); self::assertTrue($interleaved);
	}

	public function testOverlappingFirstWritersBothRemainVisible(): void
	{
		$first = $this->cache('section.first'); $second = $this->cache('section.second');
		$this->client->after = function ($method, $args) use ($second) {
			if ($method === 'eval' && str_contains($args[0], 'local values'))
			{
				$this->client->after = null; $second->set('second');
			}
		};
		$first->set('first');
		self::assertSame('first', $first->get()); self::assertSame('second', $second->get());
	}

	public function testSameSecondReplacementAndRecreationInvalidateDependency(): void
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
			$this->missing($report);
		}
	}

	public function testNonpositiveTtlPersistsAndPositiveTtlIsAtomic(): void
	{
		foreach (array(null, 0, -1, -60) as $ttl)
		{
			$cache = $this->cache('ttl'); $cache->set('value', $ttl);
			self::assertSame('value', $cache->get()); self::assertNull($cache->get_expiration());
			self::assertSame(-1, $this->client->backend->ttl($cache->value_key()));
		}
		$cache->set('value', 2592001);
		self::assertGreaterThan(2591990, $this->client->backend->ttl($cache->value_key()));
		$cache->set('short', 1); sleep(2); $this->missing($cache);
	}

	public function testOutOfRangeExpirationCannotPublishAnImmortalEntry(): void
	{
		$cache = $this->cache('too-long'); $cache->set('old');
		try { $cache->set('bad', intdiv(PHP_INT_MAX, 1000)); self::fail('Overflowing Redis expiration must fail before writing.'); }
		catch (\InvalidArgumentException $e) { self::assertSame('old', $cache->get()); }
	}

	public function testExpiredReaderCannotDeleteConcurrentReplacement(): void
	{
		foreach (array(false, true) as $clear)
		{
			$old = $this->cache('report.one'); $fresh = $this->cache('report.one');
			$old->set('old', null, array('missing.source'));
			$interleaved = false;
			$this->client->before = function ($method, $args) use ($fresh, $clear, &$interleaved) {
				if ($method === 'eval' && str_contains($args[0], "== ARGV[1]"))
				{
					$this->client->before = null;
					if ($clear) $fresh->delete_all('report');
					$fresh->set('new'); $interleaved = true;
				}
			};
			$this->missing($old);
			self::assertTrue($interleaved); self::assertSame('new', $fresh->get());
		}
	}

	public function testServerErrorIsNotReplayedAndLaterCommandsStayAligned(): void
	{
		$key = $this->namespace.':pipeline'; $this->client->keys[$key] = true;
		$backend = $this->client->backend; $backend->set($key, '0');
		try { $backend->pipeline()->incr($key)->lpush($key, 'invalid')->incr($key)->execute(); self::fail('The middle command must fail.'); }
		catch (\RedisException $e) { self::assertStringContainsString('WRONGTYPE', $e->getMessage()); }
		self::assertSame('2', $backend->get($key), 'Successful commands around an error execute exactly once.');
		self::assertSame('PONG', $backend->ping());
		self::assertSame('2', $backend->get($key), 'The failed batch must not replay on later calls.');
	}

	public function testIncompleteTransportClosesConnectionWithoutReplay(): void
	{
		$backend = $this->client->backend;
		$config = \Config::get('db.redis.'.$this->configuration['redis']['database']);
		$administrator = new \Redis_Db($config);
		$id = $backend->client('ID');
		self::assertSame(1, $administrator->client('KILL', 'ID', (string) $id));
		try { $backend->ping(); self::fail('Closed transport must fail.'); }
		catch (\RedisException $e) { self::assertStringContainsString('response', $e->getMessage()); }
		try { $backend->ping(); self::fail('The failed connection must stay closed.'); }
		catch (\RedisException $e) { self::assertStringContainsString('closed', $e->getMessage()); }
		// Cleanup uses a separate live connection and no automatic operation retry.
		$this->client->backend = $administrator;
	}

	public function testRedisFailuresAreNotConvertedToCacheMisses(): void
	{
		$cache = $this->cache('error'); $cache->set('value');
		// A real WRONGTYPE server response, not a mocked exception.
		$key = $cache->generation_key(null); $this->client->backend->del($key); $this->client->backend->lpush($key, 'wrong type');
		$this->expectException(\RedisException::class); $cache->get();
	}
}

final class CacheRedisProbe extends \Fuel\Core\Cache_Storage_Redis
{
	public function use_client($client): void { $this->connection = $client; }
	public function generation_key(?string $section): string { return $this->_generation_key($section); }
	public function value_key(): string { return $this->_get_key(); }
	protected function _set() { $this->created = 1700000000; return parent::_set(); }
}

final class CacheRedisClient
{
	public $before = null;
	public $after = null;
	public array $keys = array();
	public function __construct(public \Redis_Db $backend) {}
	public function __call(string $method, array $args): mixed
	{
		if ($this->before !== null) ($this->before)($method, $args);
		if ($method === 'eval') foreach (array_slice($args, 2, (int) $args[1]) as $key) $this->keys[$key] = true;
		if ($method === 'set') $this->keys[$args[0]] = true;
		$result = $this->backend->$method(...$args);
		if ($this->after !== null) ($this->after)($method, $args, $result);
		return $result;
	}
}

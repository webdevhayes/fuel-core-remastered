<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

/** Real file storage fixes creation/file timestamps to reproduce second collisions. */
final class CacheDependencyTest extends TestCase
{
	private array $configuration;

	protected function setUp(): void
	{
		$path = FUEL_TEST_TMP.'cache/dependencies-'.bin2hex(random_bytes(8)).DS;
		mkdir($path, 0700, true);
		$this->configuration = array('driver' => 'file', 'expiration' => null, 'file' => array('path' => $path));
	}

	private function cache(string $identifier): CacheDependencyFileProbe
	{
		return new CacheDependencyFileProbe($identifier, $this->configuration);
	}

	public function testDependencyReplacementWithinSameSecondExpiresDependent(): void
	{
		$this->cache('source')->set('first');
		$this->cache('view')->set('derived', null, array('source'));
		self::assertSame('derived', $this->cache('view')->get());
		$this->cache('source')->set('second');
		$this->expectException(\CacheExpiredException::class);
		$this->cache('view')->get();
	}

	public function testDeleteAndRecreateWithinSameSecondExpiresDependent(): void
	{
		$this->cache('source')->set('unchanged');
		$this->cache('view')->set('derived', null, array('source'));
		$this->cache('source')->delete();
		$this->cache('source')->set('unchanged');
		$this->expectException(\CacheExpiredException::class);
		$this->cache('view')->get();
	}

	public function testSectionClearAndRecreateExpiresDependent(): void
	{
		$this->cache('section.source')->set('first');
		$this->cache('view')->set('derived', null, array('section.source'));
		$this->cache('unused')->delete_all('section');
		$this->cache('section.source')->set('first');
		$this->expectException(\CacheExpiredException::class);
		$this->cache('view')->get();
	}

	public function testMissingDependencyNeverBecomesValidByBeingCreatedLater(): void
	{
		$this->cache('view')->set('derived', null, array('source'));
		$this->cache('source')->set('late');
		$this->expectException(\CacheExpiredException::class);
		$this->cache('view')->get();
	}

	public function testNonpositiveAndNullTtlAreStoredWithoutExpiration(): void
	{
		foreach (array(null, 0, -1, -86400, '0', '-60') as $ttl)
		{
			$cache = $this->cache('ttl');
			$cache->set('persistent', $ttl);
			self::assertSame('persistent', $cache->get());
			self::assertNull($cache->get_expiration());
		}
	}

	public function testRelativeFileDependencyDetectsChangedContentsWithinSameSecond(): void
	{
		$cwd = getcwd(); chdir(FUEL_TEST_TMP);
		try
		{
			file_put_contents('relative_source', 'first'); touch('relative_source', 1700000000);
			$this->cache('view')->set('derived', null, array('relative_source'));
			self::assertSame('derived', $this->cache('view')->get());
			file_put_contents('relative_source', 'other'); touch('relative_source', 1700000000);
			$this->expectException(\CacheExpiredException::class); $this->cache('view')->get();
		}
		finally { unlink('relative_source'); chdir($cwd); }
	}

	public function testOldPayloadsWithoutDependenciesRemainReadableButOldDependenciesExpire(): void
	{
		$this->cache('source')->set('source');
		$this->cache('plain')->set('legacy');
		$this->cache('derived')->set('dependent', null, array('source'));
		foreach (array('plain', 'derived') as $id)
		{
			$path = $this->configuration['file']['path'].$id.'.cache';
			$payload = file_get_contents($path);
			$tag = '{{Fuel_Cache_Properties}}'; $end = '{{/Fuel_Cache_Properties}}';
			$offset = strpos($payload, $end);
			$props = json_decode(substr($payload, strlen($tag), $offset - strlen($tag)), true);
			unset($props['version'], $props['dependency_versions']);
			file_put_contents($path, $tag.json_encode($props).$end.substr($payload, $offset + strlen($end)));
		}
		self::assertSame('legacy', $this->cache('plain')->get());
		$this->expectException(\CacheExpiredException::class);
		$this->cache('derived')->get();
	}

	public function testSeparateDirectoriesRemainBoundToEachInstance(): void
	{
		$first = $this->cache('same'); $first->set('first');
		$path = FUEL_TEST_TMP.'cache/second-'.bin2hex(random_bytes(8)).DS; mkdir($path);
		$config = $this->configuration; $config['file']['path'] = $path;
		$second = new CacheDependencyFileProbe('same', $config); $second->set('second');
		self::assertSame('first', $first->get()); self::assertSame('second', $second->get());
	}

	public function testExpiredFileReaderPreservesAConcurrentReplacement(): void
	{
		$expired = $this->cache('report'); $fresh = $this->cache('report');
		$expired->set('old', null, array('missing'));
		$expired->before_cleanup = static function () use ($fresh) { $fresh->set('fresh'); };
		try { $expired->get(); self::fail('The old value must expire.'); }
		catch (\CacheExpiredException $e) { self::assertSame('fresh', $fresh->get()); }
	}

	public function testUnreadableFileIsAnErrorRatherThanAMiss(): void
	{
		$cache = $this->cache('unreadable'); $cache->set('value');
		$path = $this->configuration['file']['path'].'unreadable.cache'; chmod($path, 0000);
		try
		{
			try { $cache->get(); self::fail('Unreadable data must raise a storage error.'); }
			catch (\FuelException $e) { self::assertNotInstanceOf(\CacheNotFoundException::class, $e); }
		}
		finally { chmod($path, 0600); }
	}

	public function testFailedPublicationLeavesNoTemporaryFile(): void
	{
		$path = $this->configuration['file']['path']; mkdir($path.'occupied.cache');
		try { $this->cache('occupied')->set('value'); self::fail('Rename onto a directory must fail.'); }
		catch (\FuelException $e)
		{
			self::assertTrue(is_dir($path.'occupied.cache'));
			self::assertSame(array(), glob($path.'*.tmp'));
		}
	}

	public function testFailedWritePreservesExistingValue(): void
	{
		$cache = $this->cache('protected'); $cache->set('old');
		$directory = $this->configuration['file']['path']; chmod($directory, 0500);
		try { $cache->set('replacement'); self::fail('A read-only directory must reject publication.'); }
		catch (\FuelException $e) { self::assertSame('old', $cache->get()); }
		finally { chmod($directory, 0700); }
	}

	public function testInvalidOrOverflowingTtlDoesNotReplaceData(): void
	{
		$cache = $this->cache('ttl-range'); $cache->set('old');
		foreach (array(INF, NAN, PHP_INT_MAX, 'bad', array()) as $ttl)
		{
			try { $cache->set('bad', $ttl); self::fail('Invalid duration must fail.'); }
			catch (\InvalidArgumentException $e) { self::assertSame('old', $cache->get()); }
		}
	}

	public function testExplicitFalseWriteResultIsNotSilentlySuccessful(): void
	{
		$cache = new CacheFailedWriteProbe('failure', array('expiration' => 30));
		try { $cache->set('value'); self::fail('An explicit backend failure must be visible.'); }
		catch (\FuelException $e) { self::assertSame(30, $cache->get_expiration()); }
	}

	public function testLargeExactIntegerDurationsNeverPublishFloatMetadata(): void
	{
		$cache = $this->cache('integer-boundary');
		$duration = PHP_INT_MAX - time() - 60;
		foreach (array($duration, (string) $duration) as $ttl)
		{
			$cache->set('large', $ttl);
			self::assertSame('large', $cache->get());
			self::assertIsInt($cache->get_expiration());
		}
		self::assertSame(PHP_INT_MAX, $cache->timestamp_for(PHP_INT_MAX - 1700000000, 1700000000));
		self::assertSame(PHP_INT_MAX, $cache->timestamp_for((string) (PHP_INT_MAX - 1700000000), 1700000000));
		try { $cache->set('ambiguous', (float) $duration); self::fail('An imprecise float duration must be rejected.'); }
		catch (\InvalidArgumentException $e) { self::assertSame('large', $cache->get()); }
	}

	public function testFailedDeleteIsAnErrorAndLeavesValueReadable(): void
	{
		$cache = $this->cache('undeletable'); $cache->set('keep');
		$directory = $this->configuration['file']['path']; chmod($directory, 0500);
		try
		{
			try { $cache->delete(); self::fail('An unlink failure must not report success.'); }
			catch (\FuelException $e) { self::assertNotInstanceOf(\CacheNotFoundException::class, $e); }
			self::assertSame('keep', $cache->get());
		}
		finally { chmod($directory, 0700); }
		$cache->delete(); $cache->delete();
		$this->expectException(\CacheNotFoundException::class); $cache->get();
	}

	public function testInaccessibleDirectoryCannotBecomeAFalseMissOrSuccessfulDelete(): void
	{
		$cache = $this->cache('hidden'); $cache->set('keep');
		$directory = $this->configuration['file']['path']; chmod($directory, 0000);
		try
		{
			foreach (array('get', 'delete') as $operation)
			{
				try { $cache->$operation(); self::fail('An inaccessible directory must raise a storage error.'); }
				catch (\FuelException $e) { self::assertNotInstanceOf(\CacheNotFoundException::class, $e); }
			}
		}
		finally { chmod($directory, 0700); }
		self::assertSame('keep', $cache->get());
	}

	public function testReadOnlyCreatedTimestampRemainsAnInteger(): void
	{
		$cache = $this->cache('timestamp');
		$cache->set('value');
		self::assertSame('value', $cache->get());
		self::assertSame(1700000000, $cache->get_created());
	}
}

final class CacheDependencyFileProbe extends \Fuel\Core\Cache_Storage_File
{
	public $before_cleanup = null;
	public function timestamp_for($ttl, $created) { return $this->_expiration_timestamp($ttl, $created); }
	protected function _delete_expired()
	{
		if ($this->before_cleanup !== null) ($this->before_cleanup)();
		parent::_delete_expired();
	}
	protected function _set()
	{
		$this->created = 1700000000;
		$result = parent::_set();
		touch($this->cache_path.$this->identifier_to_path($this->identifier).'.cache', 1700000000);
		return $result;
	}
}

final class CacheFailedWriteProbe extends \Fuel\Core\Cache_Storage_Driver
{
	protected function _set() { return false; }
	protected function _get() { return false; }
	public function delete() { $this->reset(); }
	public function delete_all($section) { return true; }
	public function check_dependencies(array $dependencies) { return true; }
}

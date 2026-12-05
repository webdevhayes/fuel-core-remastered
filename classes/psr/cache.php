<?php
/** @license MIT */

namespace Fuel\Core;

/**
 * Opt-in PSR-16 pool. Keys are opaque within a named pool; clear() never
 * flushes the application's legacy cache or another named pool.
 */
class Psr_Cache implements \Psr\SimpleCache\CacheInterface
{
	protected $prefix;
	protected $config;

	public function __construct($namespace = 'default', array $config = array())
	{
		if ( ! is_string($namespace) or $namespace === '')
		{
			throw new \Psr_Cache_InvalidArgument('A cache pool requires a non-empty string namespace.');
		}
		$this->prefix = 'psr16v1.'.hash('sha256', $namespace);
		$config['dependencies'] = array();
		$this->config = $config;
	}

	public function get($key, $default = null): mixed
	{
		return $this->operation(function () use ($key, $default) {
			try
			{
				$payload = $this->cache($key)->get();
			}
			catch (\CacheNotFoundException $exception)
			{
				return $default;
			}
			if ( ! is_array($payload) or ! array_key_exists('value', $payload))
			{
				throw new \UnexpectedValueException('The PSR cache payload is invalid.');
			}
			return $payload['value'];
		});
	}

	public function set($key, $value, $ttl = null): bool
	{
		$this->validate_key($key);
		$ttl = $this->duration($ttl);
		if ($ttl !== null and $ttl <= 0)
		{
			return $this->delete($key);
		}
		// The envelope also preserves a stored null through Fuel's legacy
		// set(null) API, which means "reuse this object's current contents".
		return $this->operation(function () use ($key, $value, $ttl) {
			$cache = $this->cache($key);
			// Keep automatic JSON handlers from changing object/value types.
			$cache->set_contents(array('value' => $value), 'serialized');
			$cache->set(null, $ttl);
			return true;
		});
	}

	public function delete($key): bool
	{
		return $this->operation(fn() => $this->cache($key)->delete() !== false);
	}

	public function clear(): bool
	{
		return $this->operation(fn() => \Cache::forge($this->prefix.'.unused', $this->config)->delete_all($this->prefix) !== false);
	}

	public function getMultiple($keys, $default = null): iterable
	{
		$values = array();
		foreach ($this->keys($keys) as $key)
		{
			$values[$key] = $this->get($key, $default);
		}
		return $values;
	}

	public function setMultiple($values, $ttl = null): bool
	{
		if ( ! is_iterable($values))
		{
			throw new \Psr_Cache_InvalidArgument('Cache values must be iterable.');
		}
		$ttl = $this->duration($ttl);
		$validated = array();
		foreach ($values as $key => $value)
		{
			// PHP converts numeric string array keys into integers before a
			// cache implementation can inspect them.
			is_int($key) and $key = (string) $key;
			$this->validate_key($key);
			$validated[$key] = $value;
		}
		$success = true;
		foreach ($validated as $key => $value)
		{
			$this->set((string) $key, $value, $ttl) or $success = false;
		}
		return $success;
	}

	public function deleteMultiple($keys): bool
	{
		$success = true;
		foreach ($this->keys($keys) as $key)
		{
			$this->delete($key) or $success = false;
		}
		return $success;
	}

	public function has($key): bool
	{
		$miss = new \stdClass();
		return $this->get($key, $miss) !== $miss;
	}

	protected function cache($key)
	{
		$this->validate_key($key);
		return \Cache::forge($this->prefix.'.'.hash('sha256', $key), $this->config);
	}

	/** Preserve failures and their cause while providing the PSR exception marker. */
	protected function operation(callable $operation)
	{
		try { return $operation(); }
		catch (\Psr\SimpleCache\CacheException $exception) { throw $exception; }
		catch (\Throwable $exception)
		{
			throw new \Psr_Cache_Exception('The cache operation failed.', 0, $exception);
		}
	}

	protected function validate_key($key)
	{
		if ( ! is_string($key) or $key === '' or preg_match('~[{}()/\\\\@:\x00-\x1f\x7f]~', $key))
		{
			throw new \Psr_Cache_InvalidArgument('Cache keys must be non-empty strings without reserved or control characters.');
		}
	}

	protected function keys($keys)
	{
		if ( ! is_iterable($keys))
		{
			throw new \Psr_Cache_InvalidArgument('Cache keys must be iterable.');
		}
		$validated = array();
		foreach ($keys as $key)
		{
			$this->validate_key($key);
			$validated[] = $key;
		}
		return $validated;
	}

	protected function duration($ttl)
	{
		if ($ttl instanceof \DateInterval)
		{
			$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
			$ttl = $now->add($ttl)->getTimestamp() - $now->getTimestamp();
		}
		if ($ttl !== null and ! is_int($ttl))
		{
			throw new \Psr_Cache_InvalidArgument('Cache TTL must be null, an integer, or a DateInterval.');
		}
		if ($ttl !== null and $ttl > PHP_INT_MAX - time())
		{
			throw new \Psr_Cache_InvalidArgument('Cache TTL exceeds the supported timestamp range.');
		}
		return $ttl;
	}
}

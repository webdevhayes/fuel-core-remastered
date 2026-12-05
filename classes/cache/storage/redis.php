<?php
/**
 * Fuel is a fast, lightweight, community driven PHP 5.4+ framework.
 *
 * @package    Fuel
 * @version    1.9-dev
 * @author     Fuel Development Team
 * @license    MIT License
 * @copyright  2010-2026 Fuel Development Team
 * @link       https://fuelphp.com
 */

namespace Fuel\Core;

class Cache_Storage_Redis extends \Cache_Storage_Driver
{
	const PROPS_TAG = 'Fuel_Cache_Properties';
	const KEY_VERSION = 'fuel:v2:';

	protected $config = array();

	/** Connections are selected per configured database, never by first use. */
	protected $connection;
	protected $_read_key = null;
	protected $_read_payload = null;

	public function __construct($identifier, $config)
	{
		parent::__construct($identifier, $config);
		$this->config = $config['redis'] ?? array();
		foreach (array('cache_id' => 'fuel', 'database' => 'default') as $key => $default)
		{
			$value = $this->config[$key] ?? $default;
			$this->config[$key] = is_string($value) && $value !== '' ? $value : $default;
		}
		if (array_key_exists('expiration', $this->config))
		{
			$this->expiration = $this->config['expiration'];
		}
		$this->connection = \Redis_Db::instance($this->config['database']);
	}

	/** Delete the current item; explicit deletion is independent of earlier reads. */
	public function delete()
	{
		$generations = $this->_get_generations();
		$keys = array_merge(array_keys($generations), array($this->_key_from_generations($generations)));
		$this->_eval(<<<'LUA'
for i = 1, #KEYS - 1 do
    if redis.call('GET', KEYS[i]) ~= ARGV[i] then return 0 end
end
return redis.call('DEL', KEYS[#KEYS])
LUA
		, $keys, array_values($generations));
		$this->reset();
	}

	/** Compare and delete the exact payload whose expiration was checked. */
	protected function _delete_expired()
	{
		if ($this->_read_key !== null and $this->_read_payload !== null)
		{
			$this->_eval(<<<'LUA'
if redis.call('GET', KEYS[1]) == ARGV[1] then
    return redis.call('DEL', KEYS[1])
end
return 0
LUA
			, array($this->_read_key), array($this->_read_payload));
		}
		$this->_read_key = $this->_read_payload = null;
		$this->reset();
	}

	/**
	 * Invalidate exactly this namespace or a section and all descendants.
	 * Only null clears the namespace; '0' is an ordinary section. Root item
	 * 'users' does not belong to section 'users' (which contains 'users.one').
	 * Values remain physically present until TTL/eviction, never scanned/flushed.
	 */
	public function delete_all($section)
	{
		if ($section !== null)
		{
			if ( ! is_string($section) and ! is_int($section))
			{
				throw new \InvalidArgumentException('A cache section must be a non-empty string, or null to clear the namespace.');
			}
			$section = static::stringify_identifier($section);
		}
		if ($this->connection->set($this->_generation_key($section), $this->_new_key()) !== true)
		{
			throw new \FuelException('Redis failed to invalidate a cache generation.');
		}
		return true;
	}

	protected function prep_contents()
	{
		return '{{'.static::PROPS_TAG.'}}'.json_encode($this->_properties(), JSON_THROW_ON_ERROR)
			.'{{/'.static::PROPS_TAG.'}}'.$this->contents;
	}

	protected function unprep_contents($payload)
	{
		$start = '{{'.static::PROPS_TAG.'}}';
		$end = '{{/'.static::PROPS_TAG.'}}';
		if ( ! is_string($payload) or ! str_starts_with($payload, $start)
			or ($position = strpos($payload, $end, strlen($start))) === false)
		{
			throw new \UnexpectedValueException('Cache has bad formatting');
		}
		$props = json_decode(substr($payload, strlen($start), $position - strlen($start)), true);
		if ( ! is_array($props))
		{
			throw new \UnexpectedValueException('Cache properties retrieval failed');
		}
		$this->_load_properties($props);
		$this->contents = substr($payload, $position + strlen($end));
	}

	protected function _set()
	{
		if ($this->expiration !== null and $this->expiration > intdiv(PHP_INT_MAX, 1000))
		{
			throw new \InvalidArgumentException('Redis expiration exceeds its signed millisecond timestamp range.');
		}
		// Never retry across a clear: computed data belongs to this snapshot.
		$generations = $this->_get_generations();
		$keys = array_merge(array_keys($generations), array($this->_key_from_generations($generations)));
		$arguments = array_merge(array_values($generations), array($this->prep_contents(), $this->expiration === null ? '' : (string) $this->expiration));
		$result = $this->_eval(<<<'LUA'
for i = 1, #KEYS - 1 do
    if redis.call('GET', KEYS[i]) ~= ARGV[i] then return 0 end
end
if ARGV[#KEYS + 1] == '' then
    redis.call('SET', KEYS[#KEYS], ARGV[#KEYS])
else
    redis.call('SET', KEYS[#KEYS], ARGV[#KEYS], 'EXAT', ARGV[#KEYS + 1])
end
return 1
LUA
		, $keys, $arguments);
		if ($result !== 0 and $result !== 1)
		{
			throw new \FuelException('Redis returned an invalid cache write result.');
		}
		// Zero is an overlapping invalidation, not a transport/backend failure.
		return true;
	}

	protected function _get()
	{
		$this->_read_key = $this->_read_payload = null;
		$generations = $this->_get_generations();
		$key = $this->_key_from_generations($generations);
		$keys = array_merge(array_keys($generations), array($key));
		$payload = $this->_eval(<<<'LUA'
for i = 1, #KEYS - 1 do
    if redis.call('GET', KEYS[i]) ~= ARGV[i] then return false end
end
return redis.call('GET', KEYS[#KEYS])
LUA
		, $keys, array_values($generations));
		if ($payload === null)
		{
			return false;
		}
		try
		{
			$this->unprep_contents($payload);
		}
		catch (\UnexpectedValueException $e)
		{
			return false;
		}
		$this->_read_key = $key;
		$this->_read_payload = $payload;
		return true;
	}

	/** Every script declares all accessed keys; one namespace shares a hash tag. */
	protected function _eval($script, array $keys, array $arguments)
	{
		return $this->connection->eval($script, (string) count($keys), ...array_merge($keys, $arguments));
	}

	protected function _new_key()
	{
		return bin2hex(random_bytes(16));
	}

	protected function _generation_key($section)
	{
		return static::KEY_VERSION.'{'.hash('sha256', $this->config['cache_id']).'}:g:'
			.($section === null ? 'root' : hash('sha256', $section));
	}

	protected function _key_from_generations(array $generations)
	{
		return static::KEY_VERSION.'{'.hash('sha256', $this->config['cache_id']).'}:v:'
			.hash('sha256', serialize(array($this->identifier, $generations)));
	}

	protected function _get_key($remove = false)
	{
		return $this->_key_from_generations($this->_get_generations());
	}

	/**
	 * Atomic initialization of the whole ancestor chain. Missing metadata gets
	 * unpredictable identities, so old values cannot reappear after eviction.
	 */
	protected function _get_generations()
	{
		$keys = array($this->_generation_key(null));
		$parts = explode('.', $this->identifier);
		array_pop($parts);
		$path = array();
		foreach ($parts as $part)
		{
			$path[] = $part;
			$keys[] = $this->_generation_key(implode('.', $path));
		}
		$candidates = array();
		foreach ($keys as $key)
		{
			$candidates[] = $this->_new_key();
		}
		$values = $this->_eval(<<<'LUA'
local values = {}
for i, key in ipairs(KEYS) do
    local value = redis.call('GET', key)
    if not value then
        value = ARGV[i]
        redis.call('SET', key, value)
    end
    values[i] = value
end
return values
LUA
		, $keys, $candidates);
		if ( ! is_array($values) or count($values) !== count($keys))
		{
			throw new \FuelException('Redis cache generations are unavailable.');
		}
		foreach ($values as $value)
		{
			if ( ! is_string($value) or preg_match('/^[a-f0-9]{32}$/D', $value) !== 1)
			{
				throw new \FuelException('Redis cache generation is invalid.');
			}
		}
		return array_combine($keys, $values);
	}
}

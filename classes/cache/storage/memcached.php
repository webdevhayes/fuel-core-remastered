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

class Cache_Storage_Memcached extends \Cache_Storage_Driver
{
	/**
	 * @const  string  Tag used for opening & closing cache properties
	 */
	const PROPS_TAG = 'Fuel_Cache_Properties';

	/**
	 * v2 uses namespace/section generations instead of enumerable indexes.
	 * Upgrading starts a cold cache; legacy keys are left to expire or be evicted.
	 */
	const KEY_VERSION = 'fuel:v2:';

	/**
	 * @var  array  driver specific configuration
	 */
	protected $config = array();

	/*
	 * @var  Memcached  storage for the memcached object
	 */
	protected static $memcached = false;

	/**
	 * Exact data version read successfully, used only for automatic cleanup.
	 * GET_EXTENDED requires ext-memcached 3.0 or later (the PHP 7+ extension API).
	 */
	protected $_read_key = null;
	protected $_read_cas = null;

	// ---------------------------------------------------------------------

	public function __construct($identifier, $config)
	{
		parent::__construct($identifier, $config);

		$this->config = isset($config['memcached']) ? $config['memcached'] : array();

		// make sure we have a memcache id
		$this->config['cache_id'] = $this->_validate_config('cache_id', isset($this->config['cache_id'])
			? $this->config['cache_id'] : 'fuel');

		// check for an expiration override
		$this->expiration = $this->_validate_config('expiration', isset($this->config['expiration'])
			? $this->config['expiration'] : $this->expiration);

		if (static::$memcached === false)
		{
			// make sure we have memcached servers configured
			$this->config['servers'] = $this->_validate_config('servers', isset($this->config['servers']) ? $this->config['servers'] : null);

			// do we have the PHP memcached extension available
			if ( ! class_exists('Memcached') )
			{
				throw new \FuelException('Memcached cache are configured, but your PHP installation doesn\'t have the Memcached extension loaded.');
			}

			// instantiate the memcached object
			static::$memcached = new \Memcached();

			// add the configured servers
			static::$memcached->addServers($this->config['servers']);

			// check if we can connect to all the server(s)
			$added = static::$memcached->getStats();
			foreach ($this->config['servers'] as $server)
			{
				$server = $server['host'].':'.$server['port'];
				if ( ! isset($added[$server]) or $added[$server]['pid'] == -1)
				{
					throw new \FuelException('Memcached cache is configured, but there is no connection possible. Check your configuration.');
				}
			}
		}
	}

	// ---------------------------------------------------------------------

	/**
	 * Check if other caches or files have been changed since cache creation
	 *
	 * @param   array
	 * @return  bool
	 */
	public function check_dependencies(array $dependencies)
	{
		foreach($dependencies as $dep)
		{
			// Read in the dependency's current generation, including its expiration.
			$dependency = clone $this;
			$dependency->identifier = $dep;
			if ( ! $dependency->_get() or $dependency->created > $this->created
				or ($dependency->expiration !== null and $dependency->expiration < 0))
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * Delete Cache
	 */
	public function delete()
	{
		// get the memcached key for the cache identifier
		$key = $this->_get_key();

		// delete the key from the memcached server
		if ($key and static::$memcached->delete($key) === false)
		{
			if (static::$memcached->getResultCode() !== \Memcached::RES_NOTFOUND)
			{
				throw new \FuelException('Memcached returned error code "'.static::$memcached->getResultCode().'" on delete. Check your configuration.');
			}
		}

		$this->reset();
	}

	/**
	 * Retire only the data version whose expiration/dependencies were checked.
	 * A short-lived invalid payload acts as a tombstone. Deleting after CAS would
	 * race with a subsequent writer, so let the tombstone expire on the server.
	 */
	protected function _delete_expired()
	{
		if ($this->_read_key !== null and $this->_read_cas !== null)
		{
			if ( ! static::$memcached->cas($this->_read_cas, $this->_read_key, '', 1))
			{
				$result = static::$memcached->getResultCode();
				if ($result !== \Memcached::RES_DATA_EXISTS and $result !== \Memcached::RES_NOTFOUND
					and $result !== \Memcached::RES_NOTSTORED)
				{
					throw new \FuelException('Memcached returned error code "'.$result.'" on expiry cleanup. Check your configuration.');
				}
			}
		}

		$this->_read_key = $this->_read_cas = null;
		$this->reset();
	}

	/**
	 * Invalidate a namespace, or a section and all its descendant sections.
	 *
	 * Only null means the entire namespace. Empty strings are invalid; "0" is
	 * an ordinary section. The item named exactly like a section is not inside
	 * that section (delete_all('users') removes 'users.one', not 'users').
	 *
	 * A write overlapping a clear may belong to the old generation and be
	 * discarded. Old values cannot become visible again if metadata is evicted.
	 * Values are reclaimed by their TTL or Memcached eviction, not a server flush.
	 *
	 * @param   null|string  $section  limit purge to subsection
	 * @return  bool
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

		if (static::$memcached->set($this->_generation_key($section), $this->_new_key(), 0) === false)
		{
			throw new \FuelException('Memcached returned error code "'.static::$memcached->getResultCode().'" on invalidation. Check your configuration.');
		}

		return true;
	}

	// ---------------------------------------------------------------------

	/**
	 * Prepend the cache properties
	 *
	 * @return  string
	 */
	protected function prep_contents()
	{
		$properties = array(
			'created'          => $this->created,
			'expiration'       => $this->expiration,
			'dependencies'     => $this->dependencies,
			'content_handler'  => $this->content_handler,
		);
		$properties = '{{'.static::PROPS_TAG.'}}'.json_encode($properties).'{{/'.static::PROPS_TAG.'}}';

		return $properties.$this->contents;
	}

	/**
	 * Remove the prepended cache properties and save them in class properties
	 *
	 * @param   string
	 * @throws \UnexpectedValueException
	 */
	protected function unprep_contents($payload)
	{
		if ( ! is_string($payload))
		{
			throw new \UnexpectedValueException('Cache has bad formatting');
		}

		$properties_end = strpos($payload, '{{/'.static::PROPS_TAG.'}}');
		if ($properties_end === FALSE)
		{
			throw new \UnexpectedValueException('Cache has bad formatting');
		}

		$this->contents = substr($payload, $properties_end + strlen('{{/'.static::PROPS_TAG.'}}'));
		$props = substr(substr($payload, 0, $properties_end), strlen('{{'.static::PROPS_TAG.'}}'));
		$props = json_decode($props, true);
		if ($props === NULL)
		{
			throw new \UnexpectedValueException('Cache properties retrieval failed');
		}

		$this->created          = $props['created'];
		$this->expiration       = is_null($props['expiration']) ? null : (int) ($props['expiration'] - time());
		$this->dependencies     = $props['dependencies'];
		$this->content_handler  = $props['content_handler'];
		$this->handler_object  = null;
	}

	/**
	 * Save a cache, this does the generic pre-processing
	 *
	 * @return  bool  success
	 * @throws \FuelException
	 */
	protected function _set()
	{
		// Take one generation snapshot. Never retry this write into a generation
		// created by a concurrent clear, which would republish invalidated data.
		$key = $this->_get_key();

		$payload = $this->prep_contents();

		// calculate relative expiration time (eg. 60s)
		$expiration = !is_null($this->expiration) ? $this->expiration - time() : 0;

		// if expiration value is less than 30 days, use relative value, otherwise use unix timestamp:
		$expiration = $expiration <= 2592000 ? (int) $expiration : (int) $this->expiration;

		// write it to the memcached server
		if (static::$memcached->set($key, $payload, $expiration) === false)
		{
			throw new \FuelException('Memcached returned error code "'.static::$memcached->getResultCode().'" on write. Check your configuration.');
		}

		return true;
	}

	/**
	 * Load a cache, this does the generic post-processing
	 *
	 * @return  bool  success
	 */
	protected function _get()
	{
		$this->_read_key = $this->_read_cas = null;
		$generations = $this->_get_generations();
		$key = $this->_key_from_generations($generations);

		// fetch the cached data from the Memcached server
		$entry = static::$memcached->get($key, null, \Memcached::GET_EXTENDED);
		if ($entry === false)
		{
			if (static::$memcached->getResultCode() !== \Memcached::RES_NOTFOUND)
			{
				throw new \FuelException('Memcached returned error code "'.static::$memcached->getResultCode().'" on read. Check your configuration.');
			}
			return false;
		}

		// Reject a generation changed before this read's final metadata check.
		$current = $this->_read_generations(array_keys($generations));
		foreach ($generations as $name => $generation)
		{
			if ( ! isset($current[$name]) or $current[$name] !== $generation)
			{
				return false;
			}
		}

		try
		{
			$this->unprep_contents($entry['value']);
		}
		catch (\UnexpectedValueException $e)
		{
			return false;
		}

		$this->_read_key = $key;
		$this->_read_cas = $entry['cas'];

		return true;
	}

	/**
	 * validate a driver config value
	 *
	 * @param   string  $name  name of the config variable to validate
	 * @param   mixed   $value
	 * @return  mixed
	 * @throws \FuelException
	 */
	protected function _validate_config($name, $value)
	{
		switch ($name)
		{
			case 'cache_id':
				if ( ! is_string($value) or $value === '')
				{
					$value = 'fuel';
				}
			break;

			case 'expiration':
				if (empty($value) or ! is_numeric($value))
				{
					$value = null;
				}
			break;

			case 'servers':
				// do we have a servers config
				if ( empty($value) OR ! is_array($value))
				{
					$value = array('default' => array('host' => '127.0.0.1', 'port' => '11211'));
				}

				// validate the servers
				foreach ($value as $key => $server)
				{
					// do we have a host?
					if ( ! isset($server['host']) OR ! is_string($server['host']))
					{
						throw new \FuelException('Invalid Memcached server definition in the cache configuration.');
					}
					// do we have a port number?
					if ( ! isset($server['port']) OR ! is_numeric($server['port']) OR $server['port'] < 1025 OR $server['port'] > 65535)
					{
						throw new \FuelException('Invalid Memcached server definition in the cache configuration.');
					}
					// do we have a relative server weight?
					if ( ! isset($server['weight']) OR ! is_numeric($server['weight']) OR $server['weight'] < 0)
					{
						// set a default
						$value[$key]['weight'] = 0;
					}
				}
			break;

			default:
			break;
		}

		return $value;
	}

	/**
	 * Get the versioned key belonging to the current identifier/generations.
	 *
	 * @param   bool  $remove  retained for compatibility; there is no index to remove
	 * @return  string
	 */
	protected function _get_key($remove = false)
	{
		return $this->_key_from_generations($this->_get_generations());
	}

	/**
	 * Generate an unpredictable generation token, never a reusable default.
	 *
	 * @return  string
	 */
	protected function _new_key()
	{
		return bin2hex(random_bytes(16));
	}

	/**
	 * Namespace and section are independently encoded to avoid dotted-ID
	 * collisions. Hashing also bounds every Memcached key below 250 bytes.
	 *
	 * @param   null|string  $section  null denotes the namespace generation
	 * @return  string
	 */
	protected function _generation_key($section)
	{
		return static::KEY_VERSION.hash('sha256', $this->config['cache_id']).':g:'
			.($section === null ? 'root' : hash('sha256', $section));
	}

	/**
	 * Derive the data key from the complete ancestor-generation snapshot.
	 *
	 * @param   array  $generations
	 * @return  string
	 */
	protected function _key_from_generations(array $generations)
	{
		return static::KEY_VERSION.hash('sha256', $this->config['cache_id']).':v:'
			.hash('sha256', serialize(array($this->identifier, $generations)));
	}

	/**
	 * Fetch metadata together; connection errors are not ordinary cache misses.
	 */
	protected function _read_generations(array $keys)
	{
		$generations = static::$memcached->getMulti($keys);
		$result = static::$memcached->getResultCode();
		if ($generations === false or ($result !== \Memcached::RES_SUCCESS and $result !== \Memcached::RES_NOTFOUND))
		{
			throw new \FuelException('Memcached returned error code "'.static::$memcached->getResultCode().'" on metadata read. Check your configuration.');
		}
		return $generations;
	}

	/**
	 * Read or atomically initialize the root and every ancestor section token.
	 * No local memoization: another worker can invalidate between any two calls.
	 * A missing/evicted token is replaced with a fresh random token, so surviving
	 * old values cannot reappear even when their metadata has been lost.
	 *
	 * @return  array  ordered metadata-key => generation-token map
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

		$found = $this->_read_generations($keys);
		$generations = array();
		foreach ($keys as $key)
		{
			for ($attempt = 0; ! isset($found[$key]) and $attempt < 5; $attempt++)
			{
				$token = $this->_new_key();
				if (static::$memcached->add($key, $token, 0))
				{
					$found[$key] = $token;
					break;
				}
				if (static::$memcached->getResultCode() !== \Memcached::RES_NOTSTORED
					and static::$memcached->getResultCode() !== \Memcached::RES_DATA_EXISTS)
				{
					throw new \FuelException('Memcached returned error code "'.static::$memcached->getResultCode().'" on metadata initialization. Check your configuration.');
				}

				// Another worker initialized this key first. Use its winning token.
				$found = array_merge($found, $this->_read_generations(array($key)));
			}
			if ( ! isset($found[$key]) or ! is_string($found[$key])
				or preg_match('/^[a-f0-9]{32}$/D', $found[$key]) !== 1)
			{
				throw new \FuelException('Memcached cache generation is unavailable or invalid.');
			}
			$generations[$key] = $found[$key];
		}

		return $generations;
	}
}

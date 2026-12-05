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

abstract class Cache_Storage_Driver
{
	/**
	 * @var  array  defines which class properties are gettable with get_... in the __call() method
	 */
	protected static $_gettable = array('created', 'expiration', 'dependencies', 'identifier');

	/**
	 * @var  array  defines which class properties are settable with set_... in the __call() method
	 */
	protected static $_settable = array('expiration', 'dependencies', 'identifier');

	/**
	 * @var  string  name of the content handler driver
	 */
	protected $content_handler = null;

	/**
	 * @var  Cache_Handler_Driver  handles and formats the cache's contents
	 */
	protected $handler_object = null;

	/**
	 * @var  string  the cache's name, either string or md5'd serialization of something else
	 */
	protected $identifier = null;

	/**
	 * @var  int  timestamp of creation of the cache
	 */
	protected $created = null;

	/**
	 * Per-write identity and the exact dependency identities observed at write.
	 * Unlike created, these do not lose updates within the same second.
	 */
	protected $version = null;
	protected $dependency_versions = null;

	/**
	 * @var  int  timestamp when this cache will expire
	 */
	protected $expiration = null;

	/**
	 * @var  array  contains identifiers of other caches this one depends on
	 */
	protected $dependencies = array();

	/**
	 * @var  mixed  the contents of this
	 */
	protected $contents = null;

	/**
	 * @var  string  loaded driver
	 */
	protected $driver = null;

	/**
	 * Abstract method that should take care of the storage engine specific reading. Needs to set the object properties:
	 * - created
	 * - expiration
	 * - dependencies
	 * - contents
	 * - content_handler
	 *
	 * @return  bool  success of the operation
	 */
	abstract protected function _get();

	/**
	 * Abstract method that should take care of the storage engine specific writing. Needs to write the object properties:
	 * - created
	 * - expiration
	 * - dependencies
	 * - contents
	 * - content_handler
	 */
	abstract protected function _set();

	/**
	 * Should delete this cache instance, should also run reset() afterwards
	 */
	abstract public function delete();

	/**
	 * Remove the version found expired by get(). Drivers with concurrent writers
	 * can override this without changing the public explicit-delete contract.
	 */
	protected function _delete_expired()
	{
		$this->delete();
	}

	/**
	 * Flushes the whole cache for a specific storage type or just a part of it when $section is set
	 * (might not work with all storage drivers), defaults to the default storage type
	 *
	 * @param  string
	 */
	abstract public function delete_all($section);

	/**
	 * Check direct cache dependencies against their exact write identities.
	 * Dependencies refer to cache identifiers in the same configured backend.
	 *
	 * @param  array  $dependencies
	 * @return bool   either true or false on any failure
	 */
	public function check_dependencies(array $dependencies)
	{
		// Legacy payloads with dependencies have no identity snapshot. Expire
		// them once instead of preserving the old timestamp-only ambiguity.
		if ($dependencies and ! is_array($this->dependency_versions))
		{
			return false;
		}

		foreach ($dependencies as $id)
		{
			$expected = $this->dependency_versions[$id] ?? null;
			if ($expected === null or $this->_dependency_version($id) !== $expected)
			{
				return false;
			}
		}
		return true;
	}

	/** Read identity without deserializing user data or recursively following cycles. */
	protected function _dependency_version($identifier)
	{
		$dependency = clone $this;
		$dependency->identifier = $identifier;
		if ( ! $dependency->_get()
			or ($dependency->expiration !== null and $dependency->expiration <= 0))
		{
			return null;
		}
		return $dependency->version;
	}

	/** Payload metadata is shared by the built-in storage drivers. */
	protected function _properties()
	{
		return array(
			'created' => $this->created,
			'expiration' => $this->expiration,
			'dependencies' => $this->dependencies,
			'content_handler' => $this->content_handler,
			'version' => $this->version,
			'dependency_versions' => $this->dependency_versions,
		);
	}

	/** Load both current and legacy payloads without retaining prior handler state. */
	protected function _load_properties(array $props)
	{
		foreach (array('created', 'expiration', 'dependencies', 'content_handler') as $key)
		{
			if ( ! array_key_exists($key, $props))
			{
				throw new \UnexpectedValueException('Cache properties retrieval failed');
			}
		}
		if ( ! is_int($props['created']) or ! is_array($props['dependencies'])
			or ($props['expiration'] !== null and ! is_int($props['expiration']))
			or ($props['content_handler'] !== null and ! is_string($props['content_handler'])))
		{
			throw new \UnexpectedValueException('Cache properties have invalid types');
		}
		foreach ($props['dependencies'] as $dependency)
		{
			if ( ! is_string($dependency))
			{
				throw new \UnexpectedValueException('Cache dependencies have invalid types');
			}
		}
		$version = $props['version'] ?? null;
		if ($version !== null and ( ! is_string($version) or preg_match('/^[a-f0-9]{32}$/D', $version) !== 1))
		{
			throw new \UnexpectedValueException('Cache identity is invalid');
		}
		$versions = $props['dependency_versions'] ?? null;
		if ($versions !== null and ! is_array($versions))
		{
			throw new \UnexpectedValueException('Cache dependency identities are invalid');
		}
		$this->created = $props['created'];
		$this->expiration = $props['expiration'] === null ? null : $props['expiration'] - time();
		$this->dependencies = $props['dependencies'];
		$this->content_handler = $props['content_handler'];
		$this->handler_object = null;
		$this->version = $version;
		$this->dependency_versions = $versions;
	}

	/**
	 * Default constructor, any extension should either load this first or act similar
	 *
	 * @param  string $identifier the identifier for this cache
	 * @param  array  $config additional config values
	 */
	public function __construct($identifier, $config)
	{
		$this->identifier = $identifier;

		// fetch options from config and set them
		$this->expiration       = array_key_exists('expiration', $config) ? $config['expiration'] : \Config::get('cache.expiration', null);
		$this->dependencies     = array_key_exists('dependencies', $config) ? $config['dependencies'] : array();
		$this->content_handler  = array_key_exists('content_handler', $config) ? new $config['content_handler']() : null;
		$this->driver           = array_key_exists('driver', $config) ? $config['driver'] : 'file';
	}

	/**
	 * Allows for default getting and setting
	 *
	 * @param   string
	 * @param   array
	 * @return  void|mixed
	 */
	public function __call($method, $args = array())
	{
		// Allow getting any properties set in static::$_gettable
		if (substr($method, 0, 3) == 'get')
		{
			$name = substr($method, 4);
			if (in_array($name, static::$_gettable))
			{
				return $this->{$name};
			}
			else
			{
				throw new \BadMethodCallException('This property doesn\'t exist or can\'t be read.');
			}
		}
		// Allow setting any properties set in static::$_settable
		elseif (substr($method, 0, 3) == 'set')
		{
			$name = substr($method, 4);
			if (in_array($name, static::$_settable))
			{
				$this->{$name} = @$args[0];
			}
			else
			{
				throw new \BadMethodCallException('This property doesn\'t exist or can\'t be set.');
			}
			return $this;
		}
		else
		{
			throw new \BadMethodCallException('Illegal method call: ' . $method);
		}
	}

	/**
	 * Converts the identifier to a string when necessary:
	 * A int is just converted to a string, all others are serialized and then md5'd
	 *
	 * @param   mixed  $identifier
	 * @return  string
	 * @throws  \FuelException
	 */
	public static function stringify_identifier($identifier)
	{
		// Identifier may not be empty, but can be false or 0
		if ($identifier === '' || $identifier === null)
		{
			throw new \FuelException('The identifier cannot be empty, must contain a value of any kind other than null or an empty string.');
		}

		// In case of string or int just return it as a string
		if (is_string($identifier) || is_int($identifier))
		{
			// cleanup to only allow alphanumeric chars, dashes, dots & underscores
			if (preg_match('/^([a-z0-9_\.\-]*)$/iuD', $identifier) === 0)
			{
				throw new \FuelException('Cache identifier can only contain alphanumeric characters, underscores, dashes & dots.');
			}

			return (string) $identifier;
		}
		// In case of array, bool or object return the md5 of the $identifier's serialization
		else
		{
			return '_hashes.'.md5(serialize($identifier));
		}
	}

	/**
	 * Resets all properties except for the identifier, should be run by default when a delete() is triggered
	 */
	public function reset()
	{
		$this->contents			= null;
		$this->created			= null;
		$this->version = null;
		$this->dependency_versions = null;
		$this->expiration		= null;
		$this->dependencies		= array();
		$this->content_handler	= null;
		$this->handler_object	= null;
	}

	/**
	 * Front for writing the cache, ensures interchangeability of storage engines. Actual writing
	 * is being done by the _set() method which needs to be extended.
	 *
	 * @param  mixed  $contents      The content to be cached
	 * @param  int|float|string|false|null  $expiration    The time in seconds until the cache will expire, =< 0 or null means no expiration
	 * @param  array  $dependencies  array of names on which this cache depends for
	 */
	final public function set($contents = null, $expiration = false, $dependencies = array())
	{
		// Restore the configured duration even if serialization/storage fails.
		$current_expiration = $this->expiration;
		try
		{
			$duration = $expiration !== false ? $expiration : $current_expiration;
			$this->_expiration_timestamp($duration, time());

			$this->dependencies = ! empty($dependencies) ? $dependencies : $this->dependencies;
			$this->dependencies = is_array($this->dependencies) ? $this->dependencies : array($this->dependencies);
			$this->dependency_versions = array();
			foreach ($this->dependencies as $key => $id)
			{
				$id = $this->stringify_identifier($id);
				$this->dependencies[$key] = $id;
				$this->dependency_versions[$id] = $this->_dependency_version($id);
			}

			$contents = \Fuel::value($contents);
			if ($contents !== null)
			{
				$this->set_contents($contents);
			}
			$this->created = time();
			$this->version = bin2hex(random_bytes(16));
			// Preserve the documented legacy contract: null, zero and negative
			// durations mean no expiry. Positive fractional values round up.
			$this->expiration = $this->_expiration_timestamp($duration, $this->created);
			if ($this->_set() === false)
			{
				throw new \FuelException('Cache storage failed to write the value.');
			}
		}
		finally
		{
			$this->expiration = $current_expiration;
		}
	}

	/** Normalize durations without losing precision through a float conversion. */
	protected function _expiration_timestamp($duration, $created)
	{
		if ($duration === null)
		{
			return null;
		}
		if (is_int($duration))
		{
			if ($duration <= 0) return null;
		}
		elseif (is_string($duration) and preg_match('/^([+-]?)([0-9]+)$/D', trim($duration), $parts))
		{
			$digits = ltrim($parts[2], '0');
			if ($parts[1] === '-' or $digits === '') return null;
			$maximum = (string) (PHP_INT_MAX - $created);
			if (strlen($digits) > strlen($maximum)
				or (strlen($digits) === strlen($maximum) and strcmp($digits, $maximum) > 0))
			{
				throw new \InvalidArgumentException('Expiration exceeds the supported timestamp range.');
			}
			$duration = (int) $digits;
		}
		else
		{
			if ( ! is_numeric($duration) or ! is_finite((float) $duration))
			{
				throw new \InvalidArgumentException('Expiration must be a finite number.');
			}
			if ((float) $duration <= 0) return null;
			$rounded = ceil((float) $duration);
			// Fractional/scientific input outside exact IEEE-754 integer precision
			// is ambiguous. Large exact integers must use int or decimal strings.
			if ($rounded > 9007199254740991 or $rounded > PHP_INT_MAX - $created)
			{
				throw new \InvalidArgumentException('Expiration exceeds the exact supported numeric range.');
			}
			$duration = (int) $rounded;
		}
		if ($duration > PHP_INT_MAX - $created)
		{
			throw new \InvalidArgumentException('Expiration exceeds the supported timestamp range.');
		}
		return $created + $duration;
	}

	/**
	 * Front for reading the cache, ensures interchangeability of storage engines. Actual reading
	 * is being done by the _get() method which needs to be extended.
	 *
	 * @param   bool  $use_expiration
	 * @return  Cache_Storage_Driver
	 * @throws \CacheExpiredException
	 * @throws \CacheNotFoundException
	 */
	final public function get($use_expiration = true)
	{
		if ( ! $this->_get())
		{
			throw new \CacheNotFoundException('not found');
		}

		if ($use_expiration)
		{
			if ( ! is_null($this->expiration) and $this->expiration <= 0)
			{
				$this->_delete_expired();
				throw new \CacheExpiredException('expired');
			}

			// Check dependencies and handle as expired on failure
			if ( ! $this->check_dependencies($this->dependencies))
			{
				$this->_delete_expired();
				throw new \CacheExpiredException('expired');
			}
		}

		return $this->get_contents();
	}

	/**
	 * Does get() & set() in one call that takes a callback and it's arguments to generate the contents
	 *
	 * @param   string|array $callback     Valid PHP callback
	 * @param   array        $args         Arguments for the above function/method
	 * @param   int|null     $expiration   Cache expiration in seconds
	 * @param   array        $dependencies Contains the identifiers of caches this one will depend on
	 * @return  mixed
	 */
	final public function call($callback, $args = array(), $expiration = null, $dependencies = array())
	{
		try
		{
			$this->get();
		}
		catch (\CacheNotFoundException $e)
		{
			// Create the contents
			$contents = call_fuel_func_array($callback, $args);

			$this->set($contents, $expiration, $dependencies);
		}

		return $this->get_contents();
	}

	/**
	 * Set the contents with optional handler instead of the default
	 *
	 * @param   mixed
	 * @param   string
	 * @return  Cache_Storage_Driver
	 */
	public function set_contents($contents, $handler = NULL)
	{
		$this->contents = $contents;
		$this->set_content_handler($handler);
		$this->contents = $this->handle_writing($contents);
		return $this;
	}

	/**
	 * Fetches contents
	 *
	 * @return  mixed
	 */
	public function get_contents()
	{
		return $this->handle_reading($this->contents);
	}

	/**
	 * Decides a content handler that makes it possible to write non-strings to a file
	 *
	 * @param   string
	 * @return  Cache_Storage_Driver
	 */
	protected function set_content_handler($handler)
	{
		$this->handler_object = null;
		$this->content_handler = (string) $handler;
		return $this;
	}

	/**
	 * Gets a specific content handler
	 *
	 * @param   string
	 * @return  Cache_Handler_Driver
	 */
	public function get_content_handler($handler = null)
	{
		if ( ! empty($this->handler_object))
		{
			return $this->handler_object;
		}

		// When not yet set, use $handler or detect the preferred handler (string = string, otherwise serialize)
		if (empty($this->content_handler))
		{
			if ( ! empty($handler))
			{
				$this->content_handler = $handler;
			}
			elseif (is_string($this->contents))
			{
				$this->content_handler = \Config::get('cache.string_handler', 'string');
			}
			else
			{
				$type = is_object($this->contents) ? get_class($this->contents) : gettype($this->contents);
				$this->content_handler = \Config::get('cache.'.$type.'_handler', 'serialized');
			}
		}

		$class = '\\Cache_Handler_'.ucfirst($this->content_handler);
		$this->handler_object = new $class();

		return $this->handler_object;
	}

	/**
	 * Converts the contents the cachable format
	 *
	 * @param $contents
	 * @return  string
	 */
	protected function handle_writing($contents)
	{
		return $this->get_content_handler()->writable($contents);
	}

	/**
	 * Converts the cachable format to the original value
	 *
	 * @param $contents
	 * @return  mixed
	 */
	protected function handle_reading($contents)
	{
		return $this->get_content_handler()->readable($contents);
	}
}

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

class Cache_Storage_File extends \Cache_Storage_Driver
{
	/**
	 * @const  string  Tag used for opening & closing cache properties
	 */
	const PROPS_TAG = 'Fuel_Cache_Properties';

	/**
	 * @var  string  File caching basepath
	 */
	protected static $path = '';

	/** Each instance retains its configured directory. */
	protected $cache_path = '';
	protected $_read_path = null;
	protected $_read_payload = null;

	/**
	 * @var  array  driver specific configuration
	 */
	protected $config = array();

	// ---------------------------------------------------------------------

	public static function _init()
	{
		\Config::load('file', true);

		// make sure the configured chmod values are octal
		$chmod = \Config::get('file.chmod.folders', 0777);
		is_string($chmod) and \Config::set('file.chmod.folders', octdec($chmod));
		$chmod = \Config::get('file.chmod.files', 0666);
		is_string($chmod) and \Config::set('file.chmod.files', octdec($chmod));
	}

	// ---------------------------------------------------------------------

	public function __construct($identifier, $config)
	{
		parent::__construct($identifier, $config);

		$this->config = isset($config['file']) ? $config['file'] : array();

		// check for an expiration override
		$this->expiration = $this->_validate_config('expiration', isset($this->config['expiration'])
			? $this->config['expiration'] : $this->expiration);

		// determine the file cache path
		$this->cache_path = !empty($this->config['path'])
			? $this->config['path'] : \Config::get('cache_dir', APPPATH.'cache'.DS);
		$this->cache_path = rtrim($this->cache_path, '\\/').DS;
		static::$path = $this->cache_path;

		if ( ! is_dir($this->cache_path) || ! is_writable($this->cache_path))
		{
			throw new \FuelException('Cache directory does not exist or is not writable.');
		}
	}

	/**
	 * Check if other caches or files have been changed since cache creation
	 *
	 * @param   array
	 * @return  bool
	 */
	public function check_dependencies(array $dependencies)
	{
		return parent::check_dependencies($dependencies);
	}

	/** Retain the legacy relative-file dependency fallback, using content identity. */
	protected function _dependency_version($identifier)
	{
		$version = parent::_dependency_version($identifier);
		$cache_file = $this->cache_path.$this->identifier_to_path($identifier).'.cache';
		if ($version !== null or file_exists($cache_file) or ! is_file($identifier))
		{
			return $version;
		}
		$handle = @fopen($identifier, 'rb');
		if ($handle === false)
		{
			throw new \FuelException('Could not read a file cache dependency.');
		}
		try
		{
			$stat = fstat($handle);
			$hash = hash_init('sha256');
			if ($stat === false or hash_update_stream($hash, $handle) === false)
			{
				throw new \FuelException('Could not fingerprint a file cache dependency.');
			}
			return 'file:'.hash('sha256', serialize(array($stat['dev'], $stat['ino'], $stat['mtime'], $stat['ctime'], $stat['size'], hash_final($hash))));
		}
		finally
		{
			fclose($handle);
		}
	}

	/**
	 * Delete Cache
	 */
	public function delete()
	{
		$file = $this->cache_path.$this->identifier_to_path($this->identifier).'.cache';
		clearstatcache(true, $file);
		$this->_assert_readable_directory($file);
		if ((file_exists($file) or is_link($file)) and ! @unlink($file))
		{
			// A concurrent delete is still success; a remaining entry is failure.
			clearstatcache(true, $file);
			$this->_assert_readable_directory($file);
			if (file_exists($file) or is_link($file))
			{
				throw new \FuelException('Could not delete the cache file.');
			}
		}
		$this->reset();
	}

	/** An inaccessible ancestor must not turn an existing item into a false miss. */
	protected function _assert_readable_directory($file)
	{
		$directory = rtrim($this->cache_path, DS);
		$relative = trim(substr(dirname($file), strlen($directory)), DS);
		$parts = $relative === '' ? array() : explode(DS, $relative);
		for ($index = 0; ; $index++)
		{
			clearstatcache(true, $directory);
			if ( ! is_dir($directory))
			{
				if ($index === 0 or file_exists($directory) or is_link($directory))
				{
					throw new \FuelException('The cache directory is unavailable.');
				}
				return; // A readable ancestor proves the deeper path is absent.
			}
			if ( ! is_readable($directory) or (DS === '/' and ! is_executable($directory)))
			{
				throw new \FuelException('The cache directory is not accessible.');
			}
			if ( ! isset($parts[$index])) return;
			$directory .= DS.$parts[$index];
		}
	}

	/**
	 * Purge all caches
	 *
	 * @param   string  $section  limit purge to subsection
	 * @return  bool
	 */
	public function delete_all($section)
	{
		// get the cache root path and prep the requested section
		$path = rtrim($this->cache_path, '\\/').DS;
		$section = $section === null ? '' : static::identifier_to_path($section).DS;

		// if the path does not exist, bail out immediately
		if ( ! is_dir($path.$section))
		{
			return true;
		}

		// get all files in this section
		$files = \File::read_dir($path.$section, -1, array('\.cache$' => 'file'));

		// closure to recusively delete the files
		$delete = function($folder, $files) use(&$delete, $path)
		{
			$folder = rtrim($folder, '\\/').DS;

			foreach ($files as $dir => $file)
			{
				if (is_numeric($dir))
				{
					if ( ! $result = \File::delete($folder.$file))
					{
						return $result;
					}
				}
				else
				{
					if ( ! $result = ($delete($folder.$dir, $file)))
					{
						return $result;
					}
				}
			}

			// if we're processing a sub directory
			if ($folder != $path)
			{
				// remove the folder if no more files are left
				$files = \File::read_dir($folder);
				empty($files) and rmdir($folder);
			}

			return true;
		};

		return $delete($path.$section, $files);
	}

	// ---------------------------------------------------------------------

	/**
	 * Translates a given identifier to a valid path
	 *
	 * @param   string
	 * @return  string
	 */
	protected function identifier_to_path($identifier)
	{
		// replace dots with dashes
		$identifier = str_replace('.', DS, $identifier);

		return $identifier;
	}

	/**
	 * Prepend the cache properties
	 *
	 * @return  string
	 */
	protected function prep_contents()
	{
		$properties = $this->_properties();
		$properties = '{{'.self::PROPS_TAG.'}}'.json_encode($properties, JSON_THROW_ON_ERROR).'{{/'.self::PROPS_TAG.'}}';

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

		$properties_end = strpos($payload, '{{/'.self::PROPS_TAG.'}}');
		if ($properties_end === false)
		{
			throw new \UnexpectedValueException('Cache has bad formatting');
		}

		$this->contents = substr($payload, $properties_end + strlen('{{/'.self::PROPS_TAG.'}}'));
		$props = substr(substr($payload, 0, $properties_end), strlen('{{'.self::PROPS_TAG.'}}'));
		$props = json_decode($props, true);
		if ( ! is_array($props))
		{
			throw new \UnexpectedValueException('Cache properties retrieval failed');
		}

		$this->_load_properties($props);
	}

	/**
	 * Save a cache, this does the generic pre-processing
	 *
	 * @return  bool  success
	 */
	protected function _set()
	{
		$payload = $this->prep_contents();
		$file = $this->cache_path.$this->identifier_to_path($this->identifier).'.cache';
		$directory = dirname($file);
		if ( ! is_dir($directory))
		{
			$relative = substr($directory, strlen(rtrim($this->cache_path, DS)));
			$path = rtrim($this->cache_path, DS);
			foreach (explode(DS, trim($relative, DS)) as $part)
			{
				$path .= DS.$part;
				if ( ! is_dir($path) and ! @mkdir($path, \Config::get('file.chmod.folders', 0775)) and ! is_dir($path))
				{
					throw new \FuelException('Could not create the cache directory.');
				}
			}
		}

		// Publish a complete same-directory temporary file with atomic rename.
		// A partial write or failed flush must not replace an existing value.
		$temp = $file.'.'.bin2hex(random_bytes(12)).'.tmp';
		$handle = @fopen($temp, 'xb');
		if ($handle === false)
		{
			throw new \FuelException('Could not open a temporary cache file.');
		}
		try
		{
			for ($offset = 0, $length = strlen($payload); $offset < $length; $offset += $written)
			{
				$written = @fwrite($handle, substr($payload, $offset));
				if ($written === false or $written === 0)
				{
					throw new \FuelException('Could not write the complete cache file.');
				}
			}
			if ( ! @fflush($handle) or ! @chmod($temp, \Config::get('file.chmod.files', 0666)))
			{
				throw new \FuelException('Could not flush or set permissions on the cache file.');
			}
			fclose($handle);
			$handle = null;
			if ( ! @rename($temp, $file))
			{
				throw new \FuelException('Could not publish the cache file.');
			}
		}
		finally
		{
			if (is_resource($handle)) fclose($handle);
			if (is_file($temp)) @unlink($temp);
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
		$this->_read_path = $this->_read_payload = null;
		$file = $this->cache_path.$this->identifier_to_path($this->identifier).'.cache';
		$handle = @fopen($file, 'rb');
		if ($handle === false)
		{
			clearstatcache(true, $file);
			$this->_assert_readable_directory($file);
			if (file_exists($file) or is_link($file)
				or (is_dir(dirname($file)) and ! is_readable(dirname($file))))
			{
				throw new \FuelException('Could not read the cache file.');
			}
			return false;
		}
		try
		{
			if ( ! flock($handle, LOCK_SH))
			{
				throw new \FuelException('Could not lock the cache file for reading.');
			}
			$payload = stream_get_contents($handle);
			if ($payload === false)
			{
				throw new \FuelException('Could not read the complete cache file.');
			}
		}
		finally
		{
			fclose($handle);
		}
		try
		{
			$this->unprep_contents($payload);
		}
		catch (\UnexpectedValueException $e)
		{
			return false;
		}
		$this->_read_path = $file;
		$this->_read_payload = $payload;
		return true;
	}

	/** Retire only the exact expired payload, without unlinking a later writer. */
	protected function _delete_expired()
	{
		if ($this->_read_path !== null)
		{
			$handle = @fopen($this->_read_path, 'r+b');
			if ($handle !== false)
			{
				try
				{
					if ( ! flock($handle, LOCK_EX))
					{
						throw new \FuelException('Could not lock an expired cache file.');
					}
					$payload = stream_get_contents($handle);
					if ($payload === false)
					{
						throw new \FuelException('Could not read an expired cache file.');
					}
					if ($payload === $this->_read_payload and ( ! ftruncate($handle, 0) or ! fflush($handle)))
					{
						throw new \FuelException('Could not retire an expired cache file.');
					}
				}
				finally
				{
					fclose($handle);
				}
			}
			elseif (file_exists($this->_read_path))
			{
				throw new \FuelException('Could not open an expired cache file.');
			}
		}
		$this->_read_path = $this->_read_payload = null;
		$this->reset();
	}

	/**
	 * validate a driver config value
	 *
	 * @param   string  $name  name of the config variable to validate
	 * @param   mixed   $value
	 * @return  mixed
	 */
	protected function _validate_config($name, $value)
	{
		switch ($name)
		{
			case 'cache_id':
				if (empty($value) or ! is_string($value))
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
		}

		return $value;
	}
}

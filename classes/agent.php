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

/**
 * Identifies the platform, browser, robot, or mobile device from the user agent string
 *
 * This class uses PHP's get_browser() to get details from the browsers user agent
 * string. If not available, it can use a coded alternative using the php_browscap.ini
 * file from https://browscap.org/.
 *
 * @package	    Fuel
 * @subpackage  Core
 * @category    Core
 * @author      Harro Verton
 */

class Agent
{
	/**
	 * @var  array  information about the current browser
	 */
	protected const DEFAULT_PROPERTIES = array(
		'browser'             => 'unknown',
		'version'             => 0,
		'majorver'            => 0,
		'minorver'            => 0,
		'platform'            => 'unknown',
		'alpha'               => false,
		'beta'                => false,
		'win16'               => false,
		'win32'               => false,
		'win64'               => false,
		'frames'              => false,
		'iframes'             => false,
		'tables'              => false,
		'cookies'             => false,
		'backgroundsounds'    => false,
		'javascript'          => false,
		'vbscript'            => false,
		'javaapplets'         => false,
		'activexcontrols'     => false,
		'isbanned'            => false,
		'ismobiledevice'      => false,
		'issyndicationreader' => false,
		'crawler'             => false,
		'cssversion'          => 0,
		'aolversion'          => 0,
	);

	protected static $properties = self::DEFAULT_PROPERTIES;

	protected static $detected = false;

	/**
	 * @var  array  property to cache key mapping
	 */
	protected static $keys = array(
		'browser'             => 'A',
		'version'             => 'B',
		'majorver'            => 'C',
		'minorver'            => 'D',
		'platform'            => 'E',
		'alpha'               => 'F',
		'beta'                => 'G',
		'win16'               => 'H',
		'win32'               => 'I',
		'win64'               => 'J',
		'frames'              => 'K',
		'iframes'             => 'L',
		'tables'              => 'M',
		'cookies'             => 'N',
		'backgroundsounds'    => 'O',
		'javascript'          => 'P',
		'vbscript'            => 'Q',
		'javaapplets'         => 'R',
		'activexcontrols'     => 'S',
		'isbanned'            => 'T',
		'ismobiledevice'      => 'U',
		'issyndicationreader' => 'V',
		'crawler'             => 'W',
		'cssversion'          => 'X',
		'aolversion'          => 'Y',
	);

	/**
	 * @var	array	global config defaults
	 */
	protected static $defaults = array(
		'browscap' => array(
			'enabled' => true,
			'url' => 'https://browscap.org/stream?q=Lite_PHP_BrowsCapINI',
			'method' => 'curl',
			'allow_request_downloads' => false,
			'connect_timeout' => 5,
			'timeout' => 20,
			'max_bytes' => 8388608,
			'max_entries' => 50000,
			'ca_file' => null,
			 'proxy' => array(
				'host' => null,
				'port' => null,
				'auth' => 'none',
				'username' => null,
				'password' => null,
			 ),
			'file' => '',
		),
		'cache' => array(
			'driver' => '',
			'expiry' => 604800,
			'identifier' => 'fuel.agent',
		),
	);

	/**
	 * @var	array	global config items
	 */
	protected static $config = array(
	);

	/**
	 * @var	string	detected user agent string
	 */
	protected static $user_agent = '';

	// --------------------------------------------------------------------
	// public static methods
	// --------------------------------------------------------------------

	/**
	 * map the user agent string to browser specifications
	 *
	 * @return void
	 */
	public static function _init()
	{
		static::$user_agent = \Input::server('http_user_agent', '');
		is_string(static::$user_agent) or static::$user_agent = '';
		static::$properties = static::DEFAULT_PROPERTIES;
		static::$detected = false;
		static::load_config();
	}

	/**
	 * Configuration loading does not download or parse browser data.
	 */
	protected static function load_config()
	{
		// fetch and process the configuration
		\Config::load('agent', true);

		static::$config = array_replace_recursive(static::$defaults, \Config::get('agent', array()));

		// validate the browscap configuration
		if ( ! is_array(static::$config['browscap']))
		{
			static::$config['browscap'] = static::$defaults['browscap'];
		}
		else
		{
			if ( ! array_key_exists('enabled', static::$config['browscap']) or ! is_bool(static::$config['browscap']['enabled']))
			{
				static::$config['browscap']['enabled'] = true;
			}

			if ( ! array_key_exists('url', static::$config['browscap']) or ! is_string(static::$config['browscap']['url']))
			{
				static::$config['browscap']['url'] = static::$defaults['browscap']['url'];
			}

			if ( ! array_key_exists('file', static::$config['browscap']) or ! is_string(static::$config['browscap']['file']))
			{
				static::$config['browscap']['file'] = static::$defaults['browscap']['file'];
			}

			if ( ! array_key_exists('method', static::$config['browscap']) or ! is_string(static::$config['browscap']['method']))
			{
				static::$config['browscap']['method'] = static::$defaults['browscap']['method'];
			}
			static::$config['browscap']['method'] = strtolower(static::$config['browscap']['method']);
		}

		// validate the cache configuration
		if ( ! is_array(static::$config['cache']))
		{
			static::$config['cache'] = static::$defaults['cache'];
		}
		else
		{
			if ( ! array_key_exists('driver', static::$config['cache']) or ! is_string(static::$config['cache']['driver']))
			{
				static::$config['cache']['driver'] = static::$defaults['cache']['driver'];
			}

			if ( ! array_key_exists('expiry', static::$config['cache']) or ! is_numeric(static::$config['cache']['expiry']) or static::$config['cache']['expiry'] < 7200)
			{
				static::$config['cache']['expiry'] = static::$defaults['cache']['expiry'];
			}

			if ( ! array_key_exists('identifier', static::$config['cache']) or ! is_string(static::$config['cache']['identifier']))
			{
				static::$config['cache']['identifier'] = static::$defaults['cache']['identifier'];
			}
		}

		foreach (array('allow_request_downloads') as $flag)
		{
			if ( ! is_bool(static::$config['browscap'][$flag]))
			{
				throw new \FuelException('Agent browscap '.$flag.' must be a boolean.');
			}
		}
		foreach (array('connect_timeout' => 30, 'timeout' => 300) as $setting => $maximum)
		{
			$value = static::$config['browscap'][$setting];
			if ( ! is_numeric($value) or ! is_finite((float) $value) or $value <= 0 or $value > $maximum)
			{
				throw new \FuelException('Agent browscap '.$setting.' is outside the supported bounds.');
			}
		}
		foreach (array('max_bytes' => 134217728, 'max_entries' => 100000) as $setting => $maximum)
		{
			$value = static::$config['browscap'][$setting];
			if ( ! is_int($value) or $value < 1 or $value > $maximum)
			{
				throw new \FuelException('Agent browscap '.$setting.' must be a positive bounded integer.');
			}
		}
	}

	/**
	 * Load capabilities only when a capability accessor needs them.
	 */
	protected static function detect()
	{
		if (static::$detected)
		{
			return;
		}
		static::$properties = static::DEFAULT_PROPERTIES;
		static::$detected = true;
		if (static::$user_agent === '')
		{
			return;
		}

		if (static::$config['browscap']['method'] == 'local' or ini_get('browscap') == '' or false === $browser = get_browser(static::$user_agent, true))
		{
			$browser = static::get_from_browscap();
		}
		if ($browser)
		{
			static::$properties = array_merge(static::DEFAULT_PROPERTIES, array_change_key_case($browser));
		}
		static::$detected = true;
	}

	/**
	 * Explicit deployment/CLI refresh. Invalid downloads never replace a good
	 * compiled snapshot. Cache backend durability remains the driver's contract.
	 *
	 * @return bool
	 * @throws \FuelException
	 */
	public static function refresh_browscap()
	{
		if (PHP_SAPI !== 'cli' and PHP_SAPI !== 'phpdbg')
		{
			throw new \FuelException('Refresh browscap from a CLI or deployment job.');
		}
		static::load_config();
		if ( ! static::$config['browscap']['enabled'])
		{
			throw new \FuelException('Manual browscap refresh is disabled.');
		}
		static::parse_browscap();
		return true;
	}

	// --------------------------------------------------------------------

	/**
	 * get the normalized browser name
	 *
	 * @return	string
	 */
	public static function browser()
	{
		static::detect();
		return static::$properties['browser'];
	}

	// --------------------------------------------------------------------

	/**
	 * Get the browser platform
	 *
	 * @return	string
	 */
	public static function platform()
	{
		static::detect();
		return static::$properties['platform'];
	}

	// --------------------------------------------------------------------

	/**
	 * Get the Browser Version
	 *
	 * @return	string
	 */
	public static function version()
	{
		static::detect();
		return static::$properties['version'];
	}

	// --------------------------------------------------------------------

	/**
	 * Get any browser property
	 *
	 * @param   string $property
	 * @return	string|null
	 */
	public static function property($property = null)
	{
		static::detect();
		$property === null and $property = '';
		if ( ! is_string($property))
		{
			throw new \TypeError('Agent::property() expects a string or null name.');
		}
		$property = strtolower($property);
		return array_key_exists($property, static::$properties) ? static::$properties[$property] : null;
	}

	// --------------------------------------------------------------------

	/**
	 * Get all browser properties
	 *
	 * @return	array
	 */
	public static function properties()
	{
		static::detect();
		return static::$properties;
	}

	// --------------------------------------------------------------------

	/**
	 * check if the current browser is a robot or crawler
	 *
	 * @return	bool
	 */
	public static function is_robot()
	{
		static::detect();
		return static::$properties['crawler'];
	}

	// --------------------------------------------------------------------

	/**
	 * check if the current browser is mobile device
	 *
	 * @return	bool
	 */
	public static function is_mobiledevice()
	{
		static::detect();
		return static::$properties['ismobiledevice'];
	}

	// --------------------------------------------------------------------

	/**
	 * check if the current browser accepts a specific language
	 *
	 * @param	string $language	optional ISO language code, defaults to 'en'
	 * @return	bool
	 */
	public static function accepts_language($language = 'en')
	{
		return (in_array(strtolower($language), static::languages(), true)) ? true : false;
	}

	// --------------------------------------------------------------------

	/**
	 * check if the current browser accepts a specific character set
	 *
	 * @param	string $charset	optional character set, defaults to 'utf-8'
	 * @return	bool
	 */
	public static function accepts_charset($charset = 'utf-8')
	{
		return (in_array(strtolower($charset), static::charsets(), true)) ? true : false;
	}

	// --------------------------------------------------------------------

	/**
	 * get the list of browser accepted languages
	 *
	 * @return	array
	 */
	public static function languages()
	{
		return explode(',', preg_replace('/(;q=[0-9\.]+)/i', '', strtolower(trim(\Input::server('http_accept_language', '')))));
	}

	// --------------------------------------------------------------------

	/**
	 * get the list of browser accepted charactersets
	 *
	 * @return	array
	 */
	public static function charsets()
	{
		return explode(',', preg_replace('/(;q=.+)/i', '', strtolower(trim(\Input::server('http_accept_charset', '')))));
	}

	// --------------------------------------------------------------------
	// internal static methods
	// --------------------------------------------------------------------

	/**
	 * use the parsed php_browscap.ini file to find a user agent match
	 *
	 * @return	mixed	array if a match is found, of false if not cached yet
	 */
	protected static function get_from_browscap()
	{
		$browscap = array();
		$created = null;
		try
		{
			$snapshot = \Cache::forge(static::$config['cache']['identifier'].'.browscap_snapshot', static::$config['cache']['driver'])->get(false);
			if (is_array($snapshot) and ($snapshot['format'] ?? null) === 1 and is_array($snapshot['browsers'] ?? null))
			{
				$browscap = $snapshot['browsers'];
				$created = $snapshot['created_at'] ?? null;
			}
		}
		catch (\Exception $e)
		{
			// Optional capability detection falls back when its cache is absent.
		}

		if (empty($browscap))
		{
			try
			{
				// Existing compiled caches remain usable, including stale file caches.
				$legacy = \Cache::forge(static::$config['cache']['identifier'].'.browscap', static::$config['cache']['driver'])->get(false);
				is_array($legacy) and $browscap = $legacy;
			}
			catch (\Exception $e)
			{
				// No network or raw INI parsing occurs in the default lookup path.
			}
		}

		$stale = $created === null || ! is_numeric($created) || $created + static::$config['cache']['expiry'] < time();
		if (static::$config['browscap']['enabled'] and static::$config['browscap']['allow_request_downloads'] and (empty($browscap) or $stale))
		{
			try
			{
				$browscap = static::parse_browscap();
			}
			catch (\Exception $e)
			{
				// An explicitly enabled request refresh retains the last good data.
			}
		}

		$search = array('\*', '\?');
		$replace = array('.*', '.');

		$result = false;

		// find a match for the user agent string
		foreach($browscap as $browser => $properties)
		{
			$pattern = '@^'.str_replace($search, $replace, preg_quote($browser, '@')).'$@i';
			if (preg_match($pattern, static::$user_agent))
			{
				// store the browser name
				$properties['browser'] = $browser;

				// fetch possible parent info
				if (array_key_exists('Parent', $properties))
				{
					if (is_int($properties['Parent']) and $properties['Parent'] >= 0)
					{
						$parent = array_slice($browscap, $properties['Parent'], 1);
						unset($properties['Parent']);
						$properties = array_merge(current($parent), $properties);

						// store the browser name
						$properties['browser'] = key($parent);
					}
				}

				// normalize keys
				$properties = \Arr::replace_key($properties, array_flip(static::$keys));

				// merge it with the defaults to add missing values
				$result = array_merge(static::$properties, $properties);

				break;
			}
		}

		return $result;
	}

	// --------------------------------------------------------------------

	/**
	 * Download, validate and publish one compiled snapshot.
	 */
	protected static function parse_browscap()
	{
		$data = static::download_browscap();
		$result = static::compile_browscap($data);
		$snapshot = array('format' => 1, 'created_at' => time(), 'browsers' => $result);
		$cache = \Cache::forge(static::$config['cache']['identifier'].'.browscap_snapshot', static::$config['cache']['driver']);
		// Retain the last good snapshot after its refresh interval. Explicit
		// invalidation or backend eviction can still remove cached data.
		$cache->set($snapshot, null);
		static::$detected = false;
		return $result;
	}

	/**
	 * Read a bounded local file, or fetch HTTPS using one verified transport.
	 * The legacy 'wrapper' method is an alias for the hardened cURL transport.
	 */
	protected static function download_browscap()
	{
		$config = static::$config['browscap'];
		if ($config['method'] === 'local')
		{
			$file = $config['file'];
			if (strpos($file, '://') !== false or ! is_file($file) or ! is_readable($file))
			{
				throw new \FuelException('Agent requires a readable local browscap file.');
			}
			$data = @file_get_contents($file, false, null, 0, $config['max_bytes'] + 1);
			if ($data === false or $data === '' or strlen($data) > $config['max_bytes'])
			{
				throw new \FuelException('The local browscap file is empty, unreadable or exceeds max_bytes.');
			}
			return $data;
		}
		if ( ! in_array($config['method'], array('curl', 'wrapper'), true))
		{
			throw new \FuelException('Unsupported browscap download method.');
		}

		$url = $config['url'];
		$parts = parse_url($url);
		if ($parts === false or strtolower($parts['scheme'] ?? '') !== 'https' or empty($parts['host'])
			or isset($parts['user']) or isset($parts['pass']) or isset($parts['fragment']) or preg_match('/[\x00-\x20\x7f]/', $url))
		{
			throw new \FuelException('Agent remote browscap sources must use HTTPS without credentials or fragments.');
		}
		if ( ! extension_loaded('curl'))
		{
			throw new \FuelException('The cURL extension is required for remote browscap refresh.');
		}

		$data = '';
		$oversized = false;
		$curl = curl_init();
		$options = array(
			CURLOPT_URL => $url,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_MAXREDIRS => 0,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_CONNECTTIMEOUT_MS => (int) ceil($config['connect_timeout'] * 1000),
			CURLOPT_TIMEOUT_MS => (int) ceil($config['timeout'] * 1000),
			CURLOPT_USERAGENT => 'Fuel PHP framework - Agent class (https://fuelphp.com)',
			CURLOPT_HTTPHEADER => array('Accept-Encoding: identity'),
			CURLOPT_WRITEFUNCTION => static function ($handle, $chunk) use (&$data, &$oversized, $config) {
				if (strlen($data) + strlen($chunk) > $config['max_bytes'])
				{
					$oversized = true;
					return 0;
				}
				$data .= $chunk;
				return strlen($chunk);
			},
		);
		if (defined('CURLOPT_PROTOCOLS_STR'))
		{
			$options[CURLOPT_PROTOCOLS_STR] = 'HTTPS';
		}
		else
		{
			$options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
		}
		if ($config['ca_file'] !== null)
		{
			if ( ! is_string($config['ca_file']) or ! is_file($config['ca_file']) or ! is_readable($config['ca_file']))
			{
				throw new \FuelException('Agent ca_file must be a readable certificate bundle.');
			}
			$options[CURLOPT_CAINFO] = $config['ca_file'];
		}

		$proxy = $config['proxy'];
		if ( ! empty($proxy['host']) and ! empty($proxy['port']))
		{
			$options[CURLOPT_PROXY] = $proxy['host'];
			$options[CURLOPT_PROXYPORT] = $proxy['port'];
			if (in_array($proxy['auth'], array('basic', 'ntlm'), true))
			{
				if (empty($proxy['username']) or empty($proxy['password']))
				{
					throw new \FuelException('Agent proxy authentication requires configured credentials.');
				}
				$options[CURLOPT_PROXYAUTH] = $proxy['auth'] === 'basic' ? CURLAUTH_BASIC : CURLAUTH_NTLM;
				$options[CURLOPT_PROXYUSERPWD] = $proxy['username'].':'.$proxy['password'];
			}
		}

		try
		{
			if ( ! curl_setopt_array($curl, $options))
			{
				throw new \FuelException('Could not configure the browscap download.');
			}
			$success = curl_exec($curl);
			$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
			if ($oversized)
			{
				throw new \FuelException('The browscap response exceeds max_bytes.');
			}
			if ($success === false)
			{
				throw new \FuelException('The browscap HTTPS transfer failed (cURL '.curl_errno($curl).').');
			}
			if ($status !== 200)
			{
				throw new \FuelException('The browscap source returned HTTP '.$status.'; redirects are not followed.');
			}
			return $data;
		}
		finally
		{
			unset($curl);
		}
	}

	/**
	 * Validate the complete candidate before changing any shared cache value.
	 */
	protected static function compile_browscap($data)
	{
		if ( ! is_string($data) or $data === '' or strlen($data) > static::$config['browscap']['max_bytes'])
		{
			throw new \FuelException('Invalid or oversized browscap data.');
		}
		if (preg_match_all('/^\s*\[/m', $data) > static::$config['browscap']['max_entries'] + 1)
		{
			throw new \FuelException('The browscap data exceeds max_entries.');
		}
		$browsers = @parse_ini_string($data, true, INI_SCANNER_RAW);
		if ( ! is_array($browsers) or ! isset($browsers['DefaultProperties']) or ! is_array($browsers['DefaultProperties']))
		{
			throw new \FuelException('The downloaded data is not a browscap INI database.');
		}
		$defaults = array_change_key_case($browsers['DefaultProperties']);
		if ( ! is_string($defaults['browser'] ?? null) or $defaults['browser'] === '')
		{
			throw new \FuelException('Browscap DefaultProperties must define a browser name.');
		}
		unset($browsers['GJK_Browscap_Version']);
		if (count($browsers) < 2 or count($browsers) > static::$config['browscap']['max_entries'])
		{
			throw new \FuelException('The browscap database has no browser records or too many entries.');
		}
		foreach ($browsers as $name => $properties)
		{
			if ( ! is_string($name) or $name === '' or ! is_array($properties) or empty($properties))
			{
				throw new \FuelException('Invalid browscap section.');
			}
			foreach ($properties as $value)
			{
				if ( ! is_string($value))
				{
					throw new \FuelException('Browscap property values must be scalar strings.');
				}
			}
		}
		// Validate every section before following forward parent references.
		foreach ($browsers as $name => $properties)
		{
			$seen = array($name => true);
			$parent = $properties['Parent'] ?? null;
			while ($parent !== null)
			{
				if (isset($seen[$parent]) or ! isset($browsers[$parent]) or count($seen) > 32)
				{
					throw new \FuelException('Invalid or cyclic browscap parent chain.');
				}
				$seen[$parent] = true;
				$parent = $browsers[$parent]['Parent'] ?? null;
			}
		}

		uksort($browsers, static function ($a, $b) { return strlen($b) <=> strlen($a); });
		$index = array();
		$result = array();
		foreach ($browsers as $browser => $properties)
		{
			$index[$browser] = count($result);
			foreach ($properties as $var => $value)
			{
				if (is_numeric($value))
				{
					$properties[$var] = $value + 0;
				}
				elseif ($value === 'true' or $value === 'false')
				{
					$properties[$var] = $value === 'true';
				}
			}
			$result[$browser] = \Arr::replace_key($properties, static::$keys);
		}
		foreach ($result as &$properties)
		{
			if (isset($properties['Parent']))
			{
				if ($properties['Parent'] === 'DefaultProperties')
				{
					unset($properties['Parent']);
				}
				else
				{
					$properties['Parent'] = $index[$properties['Parent']];
				}
			}
		}
		unset($properties);
		return $result;
	}
}

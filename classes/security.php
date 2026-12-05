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

class SecurityException extends \DomainException {}

/**
 * Security Class
 *
 * @package		Fuel
 * @category	Core
 * @author		Dan Horrigan
 * @link		http://docs.fuelphp.com/classes/security.html
 */
class Security
{
	/**
	 * @var  string  the token as submitted in the cookie from the previous request
	 */
	protected static $csrf_old_token = false;

	/**
	 * @var  string  the array key for cookie & post vars to check for the token
	 */
	protected static $csrf_token_key = false;

	/**
	 * @var  string  the token for the next request
	 */
	protected static $csrf_token = false;

	/**
	 * Class init
	 *
	 * Fetches CSRF settings and current token
	 *
	 * @throws SecurityException it the CSRF token validation failed
	 * @throws FuelException if no security output filter is defined
	 */
	public static function _init()
	{
		if (static::csrf_mode() === 'session') // Reject misspellings rather than silently downgrading.
		{
			static::session_csrf_settings();
		}
		static::$csrf_token = false;
		static::$csrf_token_key = \Config::get('security.csrf_token_key', 'fuel_csrf_token');
		static::$csrf_old_token = \Input::cookie(static::$csrf_token_key, false);
		if ( ! is_string(static::$csrf_old_token) or static::$csrf_old_token === '')
		{
			static::$csrf_old_token = false;
		}

		// if csrf automatic checking is enabled, and it fails validation, bail out!
		if (\Config::get('security.csrf_autoload', false))
		{
			if ( ! static::check_request())
			{
				if (\Config::get('security.csrf_bad_request_on_fail', false))
				{
					throw new \HttpBadRequestException('CSRF validation failed, Possible hacking attempt detected!');
				}
				else
				{
					throw new \SecurityException('CSRF validation failed, Possible hacking attempt detected!');
				}
			}
		}

		// throw an exception if the output filter setting is missing from the app config
		if (\Config::get('security.output_filter', null) === null)
		{
			throw new \FuelException('There is no security.output_filter defined in your application config file');
		}

		// deal with duplicate filters, no need to slow the framework down
		foreach (array('output_filter', 'uri_filter', 'input_filter') as $setting)
		{
			$config = \Config::get('security.'.$setting, array());
			is_array($config) and \Config::set('security.'.$setting, \Arr::unique($config));
		}
	}

	/**
	 * Cleans the request URI
	 *
	 * @param  string  $uri     uri to clean
	 * @param  bool    $strict  whether to remove relative directories
	 * @return array|mixed
	 */
	public static function clean_uri($uri, $strict = false)
	{
		$filters = \Config::get('security.uri_filter', array());
		$filters = is_array($filters) ? $filters : array($filters);

		$strict and $uri = str_replace(array('//', '../'), '/', $uri);

		return static::clean($uri, $filters);
	}

	/**
	 * Cleans the global $_GET, $_POST and $_COOKIE arrays
	 */
	public static function clean_input()
	{
		$_GET		= static::clean($_GET);
		$_POST		= static::clean($_POST);
		$_COOKIE	= static::clean($_COOKIE);
	}

	/**
	 * Generic variable clean method
	 *
	 * @param  mixed   $var
	 * @param  mixed   $filters
	 * @param  string  $type
	 * @return array|mixed
	 */
	public static function clean($var, $filters = null, $type = 'security.input_filter')
	{
		// deal with objects that can be sanitized
		if ($var instanceOf \Sanitization)
		{
			$var->sanitize();
		}

		// deal with array's or array emulating objects
		elseif (is_array($var) or ($var instanceOf \Traversable and $var instanceOf \ArrayAccess))
		{
			// recurse on array values
			foreach($var as $key => $value)
			{
				$var[$key] = static::clean($value, $filters, $type);
			}
		}

		// deal with all other variable types
		else
		{
			is_null($filters) and $filters = \Config::get($type, array());
			$filters = is_array($filters) ? $filters : array($filters);

			foreach ($filters as $filter)
			{
				// is this filter a callable local function?
				if (is_string($filter) and is_callable(static::class.'::'.$filter))
				{
					$var = static::$filter($var);
				}

				// is this filter a callable function?
				elseif (is_callable($filter))
				{
					$var = call_user_func($filter, $var);
				}

				// assume it's a regex of characters to filter
				else
				{
					$var = preg_replace('#['.$filter.']#ui', '', $var);
				}
			}
		}

		return $var;
	}

	public static function xss_clean($value, array $options = array(), $spec = '')
	{
		// load our cleaner if needed
		if ( ! function_exists('htmLawed'))
		{
			import('htmlawed/htmlawed', 'vendor');
		}

		// clean all elements of the array individually
		if ( is_array($value))
		{
			foreach ($value as $k => $v)
			{
				$value[$k] = static::xss_clean($v, $options, $spec);
			}
		}

		// only strings van be cleaned
		elseif (is_string($value))
		{
			$value = htmLawed($value, array_merge(array('safe' => 1, 'balanced' => 0), $options), $spec);
		}

		return $value;
	}

	public static function strip_tags($value)
	{
		if ( ! is_array($value))
		{
			$value = preg_replace('/\x00|<[^>]*>?/', '', strip_tags($value ?? ''));
			$value = str_replace(["'", '"'], ['&#39;', '&#34;'], $value);
		}
		else
		{
			foreach ($value as $k => $v)
			{
				$value[$k] = static::strip_tags($v);
			}
		}

		return $value;
	}

	public static function htmlentities($value, $flags = null, $encoding = null, $double_encode = null)
	{
		static $already_cleaned = array();

		is_null($flags) and $flags = \Config::get('security.htmlentities_flags', ENT_QUOTES);
		is_null($encoding) and $encoding = \Fuel::$encoding;
		is_null($double_encode) and $double_encode = \Config::get('security.htmlentities_double_encode', false);

		// Nothing to escape for non-string scalars, or for already processed values
		if (is_null($value) or is_bool($value) or is_int($value) or is_float($value) or in_array($value, $already_cleaned, true))
		{
			return $value;
		}

		if (is_string($value))
		{
			$value = htmlentities($value, $flags, $encoding, $double_encode);
		}
		elseif (is_object($value) and $value instanceOf \Sanitization)
		{
			$value->sanitize();
			return $value;

		}
		elseif (is_array($value) or ($value instanceof \Iterator and $value instanceof \ArrayAccess))
		{
			// Add to $already_cleaned variable when object
			is_object($value) and $already_cleaned[] = $value;

			foreach ($value as $k => $v)
			{
				$value[$k] = static::htmlentities($v, $flags, $encoding, $double_encode);
			}
		}
		elseif ($value instanceof \Iterator or get_class($value) == 'stdClass')
		{
			// Add to $already_cleaned variable
			$already_cleaned[] = $value;

			foreach ($value as $k => $v)
			{
				$value->{$k} = static::htmlentities($v, $flags, $encoding, $double_encode);
			}
		}
		elseif (is_object($value))
		{
			// Check if the object is whitelisted and return when that's the case
			foreach (\Config::get('security.whitelisted_classes', array()) as $class)
			{
				if (is_a($value, $class))
				{
					// Add to $already_cleaned variable
					$already_cleaned[] = $value;

					return $value;
				}
			}

			// Throw exception when it wasn't whitelisted and can't be converted to String
			if ( ! method_exists($value, '__toString'))
			{
				throw new \RuntimeException('Object class "'.get_class($value).'" could not be converted to string or '.
					'sanitized as ArrayAccess. Whitelist it in security.whitelisted_classes in app/config/config.php '.
					'to allow it to be passed unchecked.');
			}

			$value = static::htmlentities((string) $value, $flags, $encoding, $double_encode);
		}

		return $value;
	}

	/**
	 * Check CSRF Token
	 *
	 * @param   string|null  $value  CSRF token, or null to read request input
	 * @return  bool
	 */
	public static function check_token($value = null)
	{
		if (static::csrf_mode() === 'session')
		{
			$value === null and $value = static::session_token_input();
			return static::check_session_token($value);
		}

		if ($value === null)
		{
			$value = \Input::param(static::$csrf_token_key, \Input::json(static::$csrf_token_key, null));
		}

		// Missing cookies and array-shaped input must never compare as valid tokens.
		if ( ! is_string($value) or $value === '' or ! is_string(static::$csrf_old_token) or static::$csrf_old_token === '')
		{
			return false;
		}

		$valid = hash_equals(static::$csrf_old_token, $value);

		// Rotate only after success, and at most once within this request.
		if ($valid and \Config::get('security.csrf_rotate', true) and
			(static::$csrf_token === false or static::$csrf_token === static::$csrf_old_token))
		{
			static::set_token(true);
		}

		return $valid;
	}

	/**
	 * Apply the configured request policy. Matching exemption verifiers must
	 * authenticate this request independently and return the boolean true.
	 */
	public static function check_request()
	{
		$method = strtoupper(\Input::method());
		$transport_method = strtoupper(\Input::server('REQUEST_METHOD', $method));
		if (static::csrf_mode() === 'session')
		{
			// Content type, AJAX and the legacy method list cannot disable protection.
			if (in_array($method, array('GET', 'HEAD', 'OPTIONS'), true) and
				in_array($transport_method, array('GET', 'HEAD', 'OPTIONS'), true))
			{
				return true;
			}
		}
		else
		{
			$methods = \Config::get('security.csrf_autoload_methods', array('post', 'put', 'patch', 'delete'));
			if ( ! in_array(strtolower($method), $methods))
			{
				return true;
			}
		}

		$exemptions = \Config::get('security.csrf_exemptions', array());
		if ( ! is_array($exemptions))
		{
			throw new \SecurityException('CSRF exemptions must be explicit method/URI verifier policies.');
		}
		$seen = array();
		foreach ($exemptions as $policy)
		{
			if ( ! is_array($policy) or ! isset($policy['method'], $policy['uri'], $policy['verify']) or
				! is_string($policy['method']) or ! preg_match('/\A[A-Z]+\z/D', $policy['method']) or
				! is_string($policy['uri']) or $policy['uri'] !== ltrim($policy['uri'], '/') or
				! is_callable($policy['verify']))
			{
				throw new \SecurityException('Each CSRF exemption requires one uppercase method, exact URI and callable verifier.');
			}
			$identity = $policy['method']."\0".$policy['uri'];
			if (isset($seen[$identity]))
			{
				throw new \SecurityException('Duplicate CSRF exemption method/URI policies are ambiguous.');
			}
			$seen[$identity] = true;
		}
		$uri = $exemptions ? ltrim(\Input::uri(), '/') : null;
		foreach ($exemptions as $policy)
		{
			if ($policy['method'] === $method and $transport_method === $method and $policy['uri'] === $uri)
			{
				// Do not accept truthy identity strings, promises, or a missing verifier.
				// Failed independent authentication cannot fall back to a CSRF token.
				return call_user_func($policy['verify'], $method, $policy['uri']) === true;
			}
		}

		return static::check_token();
	}

	/** Only the explicit compatibility and session modes are supported. */
	protected static function csrf_mode()
	{
		$mode = \Config::get('security.csrf_mode', 'legacy');
		if ($mode !== 'legacy' and $mode !== 'session')
		{
			throw new \SecurityException('security.csrf_mode must be legacy or session.');
		}
		return $mode;
	}

	/** Validate configuration before using it for signing or verification. */
	protected static function session_csrf_settings()
	{
		$name = \Config::get('security.csrf_token_key', 'fuel_csrf_token');
		if ( ! is_string($name) or ! preg_match('/\A[a-zA-Z_][a-zA-Z0-9_-]{0,127}\z/D', $name))
		{
			throw new \SecurityException('Session CSRF requires a valid form-field token name.');
		}
		$keys = \Config::get('security.csrf_keys', array());
		$key_id = \Config::get('security.csrf_key_id', 'current');
		$ttl = \Config::get('security.csrf_token_ttl', 7200);
		if ( ! is_array($keys) or count($keys) < 1 or count($keys) > 8 or
			! is_string($key_id) or ! preg_match('/\A[a-zA-Z][a-zA-Z0-9_-]{0,31}\z/D', $key_id) or
			! array_key_exists($key_id, $keys))
		{
			throw new \SecurityException('Session CSRF requires a valid active key ID and a keyring containing 1 to 8 keys.');
		}
		foreach ($keys as $id => $key)
		{
			if ( ! is_string($id) or ! preg_match('/\A[a-zA-Z][a-zA-Z0-9_-]{0,31}\z/D', $id) or
				! is_string($key) or strlen($key) < 32 or strlen($key) > 1024)
			{
				throw new \SecurityException('Session CSRF signing keys require valid IDs and 32 to 1024 bytes of secret material.');
			}
		}
		if ( ! is_int($ttl) or $ttl < 1 or $ttl > 86400)
		{
			throw new \SecurityException('security.csrf_token_ttl must be an integer from 1 to 86400 seconds.');
		}
		return array('keys' => $keys, 'key_id' => $key_id, 'ttl' => $ttl);
	}

	/** Resolve the configured authentication session; never silently create a different named one. */
	protected static function csrf_session()
	{
		$name = \Config::get('security.csrf_session', null);
		if ($name !== null and ( ! is_string($name) or $name === ''))
		{
			throw new \SecurityException('security.csrf_session must be null or an existing session cookie name.');
		}
		$session = \Session::instance($name);
		if ( ! $session instanceof \Session_Driver or $session->get_state() !== 'started' or
			! $session->get_config('encrypt_cookie') or $session->csrf_binding() === false)
		{
			throw new \SecurityException('Session CSRF requires an active session with authenticated encryption of its cookie.');
		}
		return $session;
	}

	/** Read a header or request body, never the URL or an attacker-chosen cookie. */
	protected static function session_token_input()
	{
		$header = \Config::get('security.csrf_token_header', 'X-CSRF-Token');
		if ( ! is_string($header) or ! preg_match('/\A[a-zA-Z][a-zA-Z0-9-]{0,63}\z/D', $header))
		{
			throw new \SecurityException('security.csrf_token_header must be an HTTP header name.');
		}
		$value = \Input::headers($header, null);
		if ($value !== null)
		{
			return $value;
		}
		$method = strtolower(\Input::method());
		if (in_array($method, array('post', 'put', 'patch', 'delete'), true))
		{
			$value = \Input::$method(static::$csrf_token_key, null);
			if ($value !== null)
			{
				return $value;
			}
		}
		return \Input::json(static::$csrf_token_key, null);
	}

	/** Verify a bounded, versioned token without invalidating other tabs or requests. */
	protected static function check_session_token($value)
	{
		$settings = static::session_csrf_settings();
		if ( ! is_string($value) or strlen($value) > 256 or
			! preg_match('/\Av1\.([a-zA-Z][a-zA-Z0-9_-]{0,31})\.([1-9][0-9]{0,10})\.([0-9a-f]{64})\.([0-9a-f]{64})\z/D', $value, $parts))
		{
			return false;
		}
		$issued = (int) $parts[2];
		$now = static::csrf_time();
		if ( ! isset($settings['keys'][$parts[1]]) or $issued > $now or $now - $issued >= $settings['ttl'])
		{
			return false;
		}
		$session = static::csrf_session();
		$payload = substr($value, 0, strrpos($value, '.'));
		return hash_equals(static::session_token_mac($payload, $session, $settings['keys'][$parts[1]]), $parts[4]);
	}

	/** Length-prefix the session identity; it never appears in the transmitted token. */
	protected static function session_token_mac($payload, $session, $key)
	{
		$name = $session->get_config('cookie_name');
		$binding = $session->csrf_binding();
		$message = 'FuelPHP-CSRF-v1'."\0".strlen($name).':'.$name.strlen($binding).':'.$binding.$payload;
		return hash_hmac('sha256', $message, $key);
	}

	/** Isolated for deterministic expiration regression tests. */
	protected static function csrf_time()
	{
		return time();
	}

	/**
	 * Fetch CSRF Token for the next request
	 *
	 * @return  string
	 */
	public static function fetch_token()
	{
		if (static::csrf_mode() === 'session')
		{
			$settings = static::session_csrf_settings();
			if ( ! is_string(static::$csrf_token) or
				strpos(static::$csrf_token, 'v1.'.$settings['key_id'].'.') !== 0 or
				! static::check_session_token(static::$csrf_token))
			{
				static::set_token(true);
			}
			return static::$csrf_token;
		}

		if (static::$csrf_token !== false)
		{
			return static::$csrf_token;
		}

		static::set_token(\Config::get('security.csrf_rotate', true) or ! is_string(static::$csrf_old_token) or static::$csrf_old_token === '');

		return static::$csrf_token;
	}

	/**
	 * Generate new token. Based on an example from OWASP
	 *
	 * @return string
	 */
	public static function generate_token()
	{
		// Supported PHP versions provide a CSPRNG. Fail if it fails rather than
		// falling back to time, uniqid or mt_rand. Preserve the legacy wire format.
		return hash('sha512', \Config::get('security.token_salt', '').random_bytes(64));
	}

	/**
	 * Setup the next token to be used.
	 *
	 * @param   $rotate   bool   if true, generate a new token, even if the current token is still valid
	 */
	public static function set_token($rotate = true)
	{
		if (static::csrf_mode() === 'session')
		{
			if ($rotate === false and is_string(static::$csrf_token) and static::check_session_token(static::$csrf_token))
			{
				return;
			}
			$settings = static::session_csrf_settings();
			$session = static::csrf_session();
			$payload = 'v1.'.$settings['key_id'].'.'.static::csrf_time().'.'.bin2hex(random_bytes(32));
			static::$csrf_token = $payload.'.'.static::session_token_mac($payload, $session, $settings['keys'][$settings['key_id']]);
			return; // Session mode never publishes a JavaScript-readable CSRF cookie.
		}

		// re-use old token when found (= not expired) and expiration is used (otherwise always reset)
		if ($rotate === false and is_string(static::$csrf_old_token) and static::$csrf_old_token !== '')
		{
			static::$csrf_token = static::$csrf_old_token;
		}
		// set new token for next session when necessary
		else
		{
			static::$csrf_token = static::generate_token();

			$expiration = \Config::get('security.csrf_expiration', 0);
			\Cookie::set(static::$csrf_token_key, static::$csrf_token, $expiration);
		}
	}

	/**
	 * JS fetch token
	 *
	 * Produces JavaScript fuel_csrf_token() function that will return the current
	 * CSRF token when called. Use to fill right field on form submit for AJAX operations.
	 *
	 * @return string
	 */
	public static function js_fetch_token()
	{
		return '<script type="text/javascript">'.PHP_EOL.
			'function fuel_csrf_token() {'.static::js_token_reader().'}'.PHP_EOL.
			'</script>'.PHP_EOL;
	}

	/**
	 * Produce an independently usable form-token updater. Authentication cookies
	 * may remain HttpOnly; this legacy helper reads only the configured CSRF cookie.
	 */
	public static function js_set_token()
	{
		$name = json_encode(static::$csrf_token_key, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
		return '<script type="text/javascript">'.PHP_EOL.
			'function fuel_set_csrf_token(form) {
		if (!form || !form.elements) { return; }
		var value = (function () {'.static::js_token_reader().'})();
		if (value === "") { return; }
		for (var i = 0; i < form.elements.length; i++) {
			if (form.elements[i].name === '.$name.') {
				form.elements[i].value = value;
				break;
			}
		}
	}'.PHP_EOL.'</script>'.PHP_EOL;
	}

	/** Build a function body without creating temporary JavaScript globals. */
	protected static function js_token_reader()
	{
		if (static::csrf_mode() === 'session')
		{
			// Explicit same-origin response delivery; authentication cookies remain HttpOnly.
			return 'return '.json_encode(static::fetch_token(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR).';';
		}

		$name = json_encode(static::$csrf_token_key, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
		return '
		var prefix = '.$name.' + "=";
		var cookies = document.cookie.split(";");
		for (var i = 0; i < cookies.length; i++) {
			var cookie = cookies[i].replace(/^\\s+/, "");
			if (cookie.indexOf(prefix) === 0) {
				try { return decodeURIComponent(cookie.substring(prefix.length)); }
				catch (error) { return ""; }
			}
		}
		return "";
	';
	}
}

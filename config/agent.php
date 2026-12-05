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

/**
 * -----------------------------------------------------------------------------
 *  [!] NOTICE
 * -----------------------------------------------------------------------------
 *
 *  If you need to make modifications to the default configuration,
 *  copy this file to your 'app/config' folder, and make them in there.
 *
 *  This will allow you to upgrade FuelPHP without losing your custom config.
 *
 */

return array(
	/**
	 * -------------------------------------------------------------------------
	 *  Browscap
	 * -------------------------------------------------------------------------
	 *
	 *  Manual browscap refresh configuration. Normal requests read a prepared
	 *  snapshot; run Agent::refresh_browscap() from a CLI/deployment job.
	 *
	 *  This will be used when your PHP installation has no browscap defined
	 *  in your php.ini, httpd.conf or .htaccess, and you can't configure one.
	 *
	 */

	'browscap' => array(
		/**
		 * ---------------------------------------------------------------------
		 *  Manual parsing
		 * ---------------------------------------------------------------------
		 */

		'enabled' => true,

		/**
		 * ---------------------------------------------------------------------
		 *  Source address
		 * ---------------------------------------------------------------------
		 *
		 *  Location from where the updated browscap file can be downloaded.
		 *
		 *  For major browsers and search engines only:
		 *
		 *      'https://browscap.org/stream?q=Lite_PHP_BrowsCapINI'
		 *
		 *  For the full list:
		 *
		 *      'https://browscap.org/stream?q=Full_PHP_BrowsCapINI'
		 *
		 *  Remote refresh requires cURL. TLS peer and hostname checks are always
		 *  enabled. Redirects, non-HTTPS URLs and URL credentials are rejected.
		 *
		 */

		'url' => 'https://browscap.org/stream?q=Lite_PHP_BrowsCapINI',

		// Compatibility opt-in only: refresh missing/stale data during a lookup.
		// Leave false to keep downloads and INI parsing out of web requests.
		'allow_request_downloads' => false,

		// Connection and total transfer deadlines in seconds (including body).
		'connect_timeout' => 5,
		'timeout' => 20,

		// The default body limit is 8 MiB. Verify the chosen source's size and
		// resource needs before increasing this limit (maximum 128 MiB).
		'max_bytes' => 8388608,
		'max_entries' => 50000,

		// Optional trusted CA bundle for a private HTTPS source. Null uses the
		// system CA store; there is no option to disable certificate validation.
		'ca_file' => null,

		/**
		 * ---------------------------------------------------------------------
		 *  Download method
		 * ---------------------------------------------------------------------
		 *
		 *  Method used to download the updated browscap file.
		 *
		 *  Possible values are:
		 *
		 *      'local' or 'curl'. The legacy 'wrapper' spelling remains an alias
		 *      for the same bounded, verified cURL transport.
		 *
		 */

		'method' => 'curl',

		/**
		 * ---------------------------------------------------------------------
		 *  Proxy settings
		 * ---------------------------------------------------------------------
		 *
		 *  Optional http proxy configuration.
		 *
		 *  This will be used for both the 'wrapper' and 'curl' methods.
		 *
		 */

		'proxy' => array(
			/**
			 * -----------------------------------------------------------------
			 *  Hostname or IP address of your proxy
			 * -----------------------------------------------------------------
			 *
			 *  [!] This does NOT work:
			 *
			 *      'http://proxy.example.org'
			 *
			 *  Use these instead:
			 *
			 *      'proxy.example.org' or '1.1.1.1'
			 *
			 */

			'host' => null,

			/**
			 * -----------------------------------------------------------------
			 *  TCP port number the proxy listens at
			 * -----------------------------------------------------------------
			 */

			'port' => null,

			/**
			 * -----------------------------------------------------------------
			 *  Authentication
			 * -----------------------------------------------------------------
			 *
			 *  Authentication type to use.
			 *
			 *  Possible values are:
			 *
			 *      'none', 'basic' or 'ntlm'
			 *
			 *  [!] WARNING:
			 *
			 *  'wrapper' now uses the same cURL proxy configuration as 'curl'.
			 *
			 */

			'auth' => 'none',

			/**
			 * -----------------------------------------------------------------
			 *  Credentials
			 * -----------------------------------------------------------------
			 *
			 *  If your proxy requires authentication, set username and password
			 *  here.
			 *
			 */

			'username' => null,
			'password' => null,
		 ),

		/**
		 * ---------------------------------------------------------------------
		 *  Filename
		 * ---------------------------------------------------------------------
		 *
		 *  Filename for the local browscap.ini file (for method 'local').
		 *
		 *  Default value is ''
		 *
		 */

		'file' => '/tmp/php_browscap.ini',
	),

	/**
	 * -------------------------------------------------------------------------
	 *  Cache
	 * -------------------------------------------------------------------------
	 *
	 *  A validated, compiled snapshot is stored without backend expiry. Normal
	 *  requests may keep using the last good snapshot until a deployment/CLI
	 *  refresh replaces it. Cache eviction or explicit invalidation can still
	 *  remove it; absent data produces the documented unknown/false defaults.
	 *
	 */

	'cache' => array(
		/**
		 * ---------------------------------------------------------------------
		 *  Driver
		 * ---------------------------------------------------------------------
		 *
		 *  Storage driver to use to cache agent class entries. If not defined,
		 *  the default driver defined in 'config/cache.php' will be used.
		 *
		 */

		'driver' => '',

		/**
		 * ---------------------------------------------------------------------
		 *  Expiration
		 * ---------------------------------------------------------------------
		 *
		 *  Refresh interval for the explicit request-download compatibility mode.
		 *  It does not discard the last good snapshot. With the default mode,
		 *  schedule explicit refreshes independently of incoming requests.
		 *
		 *	Default value is 604800 (every 7 days)
		 *
		 *  [!] INFO:
		 *
		 *  To prevent abuse of the site publishing the browsecap files,
		 *  you can not set the expiry time lower than 7200 (2 hours).
		 *
		 */

		'expiry' => 604800,

		/**
		 * ---------------------------------------------------------------------
		 *  Identifier
		 * ---------------------------------------------------------------------
		 *
		 *  Identifier used to store agent class cache elements
		 *
		 *	Default value is 'fuel.agent'
		 *
		 */

		'identifier' => 'fuel.agent',
	),
);

<?php
/**
 * Standalone regression bootstrap. It shares the runtime autoloader map but
 * leaves error, exception and shutdown handling to PHPUnit.
 *
 * @license MIT
 */

define('DS', DIRECTORY_SEPARATOR);
define('CRLF', "\r\n");
define('COREPATH', dirname(__DIR__, 2).DS);
define('APPPATH', __DIR__.DS.'fixtures'.DS.'app'.DS);
define('PKGPATH', __DIR__.DS.'fixtures'.DS.'packages'.DS);
define('DOCROOT', __DIR__.DS.'fixtures'.DS.'public'.DS);
define('VENDORPATH', COREPATH.'vendor'.DS);
define('MBSTRING', extension_loaded('mbstring'));
define('FUEL_START_TIME', microtime(true));
define('FUEL_START_MEM', memory_get_usage());
define('FUEL_TEST_TMP', sys_get_temp_dir().DS.'fuel-remaster-'.getmypid().'-'.bin2hex(random_bytes(6)).DS);

if ( ! is_file(VENDORPATH.'autoload.php'))
{
	throw new RuntimeException('Install development dependencies with Composer before running the regression suite.');
}

require VENDORPATH.'autoload.php';
require COREPATH.'classes/autoloader.php';
class_alias('Fuel\\Core\\Autoloader', 'Autoloader');
require COREPATH.'base.php';
require COREPATH.'bootstrap_autoload.php';
setup_autoloader();
Autoloader::add_class('Fuel\\Core\\TestCase', COREPATH.'classes/testcase_ns.php');
Autoloader::register();

Fuel::$is_test = true;
Fuel::$is_cli = true;
Fuel::$env = Fuel::TEST;
Fuel::$encoding = 'UTF-8';
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

foreach (array('cache', 'logs', 'tmp') as $directory)
{
	if ( ! mkdir(FUEL_TEST_TMP.$directory, 0700, true) and ! is_dir(FUEL_TEST_TMP.$directory))
	{
		throw new RuntimeException('Could not create an isolated test directory.');
	}
}

// Only remove the directory created by this process. No application directory
// or configured service data is deleted by this fixture cleanup.
register_shutdown_function(static function () {
	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator(FUEL_TEST_TMP, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ($files as $file)
	{
		$file->isDir() && ! $file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
	}
	rmdir(FUEL_TEST_TMP);
});

Config::load(require COREPATH.'config/config.php');
Config::load(require APPPATH.'config/config.php');
Config::set('cache_dir', FUEL_TEST_TMP.'cache'.DS);
Config::set('log_path', FUEL_TEST_TMP.'logs'.DS);
Config::set('temp_dir', FUEL_TEST_TMP.'tmp'.DS);

// Config::load() and Finder still use the real core configuration files.
Config::load('cache', true);
Config::set('cache.file.path', FUEL_TEST_TMP.'cache'.DS);

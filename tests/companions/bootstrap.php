<?php
/** Synthetic app bootstrap; never loads project-specific application data. */
error_reporting(E_ALL);
ini_set('display_errors', '1');
define('COREPATH', dirname(__DIR__, 2).DIRECTORY_SEPARATOR);
define('APPPATH', getenv('FUEL_COMPANION_APP').DIRECTORY_SEPARATOR);
define('DOCROOT', APPPATH.'public'.DIRECTORY_SEPARATOR);
define('PKGPATH', APPPATH.'packages'.DIRECTORY_SEPARATOR);
define('VENDORPATH', COREPATH.'vendor'.DIRECTORY_SEPARATOR);
define('FUEL_START_TIME', microtime(true));
define('FUEL_START_MEM', memory_get_usage());
define('COMPANION_PREFIX', getenv('FUEL_COMPANION_PREFIX'));

if ( ! preg_match('/^fc_[a-f0-9]{12}_$/D', COMPANION_PREFIX) or ! str_contains(APPPATH, 'fuel-companions-'))
{
	throw new RuntimeException('This fixture must be launched with tools/verify-companions.php.');
}
foreach (array('', 'config', 'logs', 'cache', 'cache/twig', 'tmp', 'sessions', 'public', 'packages', 'views', 'classes', 'tasks', 'migrations', 'modules', 'modules/one', 'modules/one/migrations', 'modules/two', 'modules/two/migrations') as $directory)
{
	is_dir(APPPATH.$directory) or mkdir(APPPATH.$directory, 0700, true);
}
function companion_config(string $name, array $values): void
{
	file_put_contents(APPPATH.'config/'.$name.'.php', "<?php\nreturn ".var_export($values, true).";\n");
}
companion_config('config', array(
	'locale' => 'C', 'base_url' => 'http://127.0.0.1/', 'index_file' => false,
	'log_threshold' => 0, 'profiling' => false, 'module_paths' => array(APPPATH.'modules/'),
	'security' => array('uri_filter' => array(), 'input_filter' => array(), 'output_filter' => array(), 'csrf_mode' => 'session', 'csrf_keys' => array('current' => bin2hex(random_bytes(32)))),
));
companion_config('crypt', array('sodium' => array('cipherkey' => bin2hex(random_bytes(32)))));
companion_config('session', array(
	'driver' => 'file', 'cookie_http_only' => true, 'cookie_same_site' => 'Lax', 'match_ua' => false,
	'file' => array('path' => APPPATH.'sessions/', 'cookie_name' => 'companion_session', 'gc_probability' => 0),
));
companion_config('db', array('active' => 'companion', 'companion' => array(
	'type' => 'pdo', 'connection' => array('dsn' => getenv('FUEL_TEST_MYSQL_DSN') ?: 'mysql:host=127.0.0.1', 'username' => getenv('FUEL_TEST_MYSQL_USER') ?: '', 'password' => getenv('FUEL_TEST_MYSQL_PASSWORD') ?: '', 'persistent' => false),
	'identifier' => '`', 'charset' => 'utf8mb4', 'enable_cache' => true, 'profiling' => false,
)));
$authDriver = getenv('FUEL_COMPANION_GROUP') === 'ormauth' ? 'Ormauth' : 'Simpleauth';
companion_config('auth', array('driver' => $authDriver, 'login_type' => 'username', 'salt' => 'synthetic-fixture-password-salt', 'iterations' => 10000));
foreach (array('simpleauth', 'ormauth') as $driver)
{
	companion_config($driver, array('db_connection' => 'companion', 'table_name' => COMPANION_PREFIX.'users', 'guest_login' => false, 'login_hash_salt' => 'synthetic-fixture-login-salt', 'remember_me' => array('enabled' => false)));
}
companion_config('parser', array('View_Twig' => array('auto_encode' => false, 'environment' => array('autoescape' => 'html', 'cache' => false, 'strict_variables' => true))));
companion_config('migrations', array('table' => COMPANION_PREFIX.'migration', 'flush_cache' => false));
$_SERVER = array('REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => DOCROOT.'index.php', 'REMOTE_ADDR' => '127.0.0.1', 'SERVER_NAME' => 'localhost');
$_SERVER['argc'] = 1;
$_SERVER['argv'] = array('oil');
$_GET = $_POST = $_COOKIE = array();
require COREPATH.'classes/autoloader.php';
class_alias('Fuel\\Core\\Autoloader', 'Autoloader');
require COREPATH.'bootstrap.php';
Autoloader::register();
Fuel::$env = Fuel::TEST;
Fuel::init('config.php');
// Fuel installs its own application error handler. Make every enabled warning
// and deprecation fatal for these acceptance checks, including dependencies.
set_error_handler(static function ($severity, $message, $file, $line) {
	if (error_reporting() & $severity)
	{
		throw new ErrorException($message, 0, $severity, $file, $line);
	}
	return false;
});
set_exception_handler(static function (Throwable $exception) {
	fwrite(STDERR, $exception->__toString()."\n");
	exit(1);
});

$companionChecks = 0;
$companionTables = array();
function companion_load(string $package): void
{
	Package::load($package, getenv('FUEL_COMPANION_FORKS').'/fuel-'.$package.'-remastered/');
}
function companion_check(bool $condition, string $message): void
{
	global $companionChecks;
	if ( ! $condition)
	{
		throw new RuntimeException($message);
	}
	$companionChecks++;
}
function companion_same($expected, $actual, string $message): void
{
	companion_check($expected === $actual, $message.'; expected '.var_export($expected, true).', got '.var_export($actual, true));
}
function companion_throws(string $class, callable $operation, string $message): Throwable
{
	try
	{
		$operation();
	}
	catch (Throwable $exception)
	{
		companion_check($exception instanceof $class, $message.'; got '.get_class($exception));
		return $exception;
	}
	throw new RuntimeException($message.'; no exception thrown.');
}
function companion_table(string $name, string $definition): string
{
	global $companionTables;
	$name = COMPANION_PREFIX.$name;
	DB::query('CREATE TABLE `'.$name.'` ('.$definition.') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4')->execute('companion');
	$companionTables[] = $name;
	return $name;
}
function companion_cleanup(): void
{
	global $companionTables;
	foreach (array_reverse($companionTables) as $table)
	{
		DB::query('DROP TABLE IF EXISTS `'.$table.'`')->execute('companion');
	}
	$companionTables = array();
}
function companion_done(array $details = array()): void
{
	global $companionChecks;
	companion_cleanup();
	if (class_exists('Fuel\\Core\\Session', false))
	{
		Session::instance()->close();
	}
	echo json_encode(array('group' => getenv('FUEL_COMPANION_GROUP'), 'php' => PHP_VERSION, 'checks' => $companionChecks, 'details' => $details), JSON_THROW_ON_ERROR)."\n";
}

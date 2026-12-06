<?php
/** Synthetic application: production bootstrap and real session drivers. */
$coveragePath = getenv('FUEL_CSRF_COVERAGE_PATH');
if ($coveragePath)
{
    xdebug_start_code_coverage(XDEBUG_CC_UNUSED);
    // Queue the export after production shutdown/session callbacks, so their
    // actual work is measured too. The directory belongs to this test process.
    register_shutdown_function(static function () use ($coveragePath) {
        register_shutdown_function(static function () use ($coveragePath) {
            file_put_contents($coveragePath.'/'.bin2hex(random_bytes(8)).'.cov', serialize(xdebug_get_code_coverage()));
            xdebug_stop_code_coverage();
        });
    });
}
error_reporting(E_ALL);
ini_set('display_errors', '1');
define('COREPATH', dirname(__DIR__, 3).DIRECTORY_SEPARATOR);
define('APPPATH', getenv('FUEL_CSRF_FIXTURE_APP').DIRECTORY_SEPARATOR);
define('DOCROOT', APPPATH.'public'.DIRECTORY_SEPARATOR);
define('PKGPATH', APPPATH.'packages'.DIRECTORY_SEPARATOR);
define('VENDORPATH', COREPATH.'vendor'.DIRECTORY_SEPARATOR);
define('FUEL_START_TIME', microtime(true));
define('FUEL_START_MEM', memory_get_usage());

// Separate processes can load the same existing file-session snapshot before
// either writes. The barrier belongs to this test's disposable directory.
$worker = PHP_SAPI === 'cli' ? (getenv('FUEL_CSRF_WORKER') ?: null) : null;
if ($worker !== null)
{
	$_SERVER = array('REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/token', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_USER_AGENT' => 'Fuel CSRF fixture');
	$_COOKIE = json_decode(getenv('FUEL_CSRF_COOKIES'), true, 512, JSON_THROW_ON_ERROR);
	$_GET = $_POST = array();
}

// Emulate the real front controller rather than PHP -S's per-path SCRIPT_NAME.
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = DOCROOT.'index.php';

require COREPATH.'classes/autoloader.php';
class_alias('Fuel\\Core\\Autoloader', 'Autoloader');
require COREPATH.'bootstrap.php';
Autoloader::register();
Fuel::$env = Fuel::TEST;

try
{
	Fuel::init('config.php');
	if ($worker !== null)
	{
		$session = Session::instance();
		file_put_contents(APPPATH.'worker-'.$worker.'.ready', 'ready');
		$other = $worker === 'a' ? 'b' : 'a';
		$deadline = microtime(true) + 5;
		while ( ! is_file(APPPATH.'worker-'.$other.'.ready'))
		{
			if (microtime(true) >= $deadline)
			{
				throw new RuntimeException('Concurrent session fixture barrier timed out.');
			}
			usleep(10000);
			clearstatcache();
		}
		$token = Security::fetch_token();
		$session->close();
		echo json_encode(array('token' => $token), JSON_THROW_ON_ERROR);
		return;
	}

	$path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
	if ($path === 'login')
	{
		Session::set('authenticated', true);
		Session::rotate();
	}
	elseif ($path === 'logout')
	{
		Session::destroy();
		Session::instance()->start();
	}
	elseif ($path === 'rotate-automatic')
	{
		$session = Session::instance();
		$keys = (new ReflectionProperty($session, 'keys'))->getValue($session);
		$keys['created'] = 1;
		(new ReflectionProperty($session, 'keys'))->setValue($session, $keys);
		$session->set_config('rotation_time', 1);
		$session->rotate(false);
	}
	elseif ($path === 'rotate-token')
	{
		Security::set_token(true);
	}
	elseif ($path === 'expire-session')
	{
		$session = Session::instance();
		(new ReflectionProperty($session, 'time'))->setValue($session, Date::forge(1));
	}

	$token = Security::fetch_token();
	$session = Session::instance();
	$data = array('ok' => true, 'token' => $token, 'session_id' => $session->key(), 'authenticated' => Session::get('authenticated', false));
	$session->close();
	header('Content-Type: application/json');
	header('Cache-Control: private, no-store');
	header('Vary: Cookie');
	echo json_encode($data, JSON_THROW_ON_ERROR);
}
catch (SecurityException | HttpBadRequestException $e)
{
	http_response_code(403);
	header('Content-Type: application/json');
	echo '{"error":"csrf"}';
}

catch (Throwable $e)
{
    if ($worker !== null)
    {
        fwrite(STDERR, $e->__toString());
        exit(1);
    }
    throw $e;
}

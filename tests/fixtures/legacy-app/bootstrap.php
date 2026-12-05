<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
define('DOCROOT', __DIR__.'/public/');
define('APPPATH', __DIR__.'/fuel/app/');
define('PKGPATH', __DIR__.'/fuel/packages/');
define('COREPATH', getenv('REMASTER_CORE_PATH') ?: __DIR__.'/fuel/core/');
define('FUEL_START_TIME', microtime(true));
define('FUEL_START_MEM', memory_get_usage());
if (!is_file(COREPATH.'classes/autoloader.php') || !is_dir(APPPATH)) {
    fwrite(STDERR, "Invalid application or core path\n");
    exit(1);
}
require COREPATH.'classes/autoloader.php';
class_alias('Fuel\\Core\\Autoloader', 'Autoloader');
require COREPATH.'bootstrap.php';
Autoloader::add_classes(['Arr' => APPPATH.'classes/arr.php']);
Autoloader::register();
Fuel::$env = Fuel::TEST;
Fuel::init('config.php');

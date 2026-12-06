<?php
if($argv[4]==='coverage')xdebug_start_code_coverage(XDEBUG_CC_UNUSED|XDEBUG_CC_DEAD_CODE);
register_shutdown_function(static function()use($argv){if($argv[4]==='coverage')file_put_contents($argv[2],serialize(xdebug_get_code_coverage()));});
switch($argv[3]){
case 'missing-libxml':require __DIR__.'/small_api_libxml_boundary.php';require $argv[1].'classes/fuel.php';class_alias(Fuel\Core\FuelException::class,'FuelException');require $argv[1].'classes/str.php';try{Fuel\Core\Str::is_xml('<root/>');}catch(FuelException $e){echo $e->getMessage();}break;
case 'composer-discovery':
    $root=dirname($argv[2]).'/small-composer-provider/';mkdir($root.'core',0700,true);mkdir($root.'vendor',0700,true);file_put_contents($root.'vendor/autoload.php','<?php return (object)["name"=>"external composer provider"];');define('COREPATH',$root.'core/');define('DS',DIRECTORY_SEPARATOR);require $argv[1].'bootstrap_autoload.php';echo get_composer()->name;break;
case 'missing-composer':define('COREPATH',$argv[1]);define('DS',DIRECTORY_SEPARATOR);define('VENDORPATH',dirname($argv[2]).'/missing-composer/');require $argv[1].'bootstrap_autoload.php';get_composer();break;
case 'legacy-testcase':
    class PHPUnit_Framework_TestCase{public static $expected;public static function setExpectedException($exception){self::$expected=$exception;}}
    require $argv[1].'classes/testcase.php';$test=new class extends Fuel\Core\TestCase{};$test->expectException(RuntimeException::class);echo PHPUnit_Framework_TestCase::$expected;break;
}
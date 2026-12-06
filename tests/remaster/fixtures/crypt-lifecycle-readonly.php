<?php
error_reporting(E_ALL);
if($argv[3]==='coverage')xdebug_start_code_coverage(XDEBUG_CC_UNUSED);
register_shutdown_function(function()use($argv,&$path,&$original){
    $defaults=(new ReflectionProperty(\Fuel\Core\Crypt::class,'defaults'))->getValue();
    file_put_contents($argv[2].'.json',json_encode(['key'=>$defaults['sodium']['cipherkey'],'unchanged'=>file_get_contents($path)===$original,'terminated'=>empty($GLOBALS['crypt_lifecycle_after_init'])],JSON_THROW_ON_ERROR));
    if($argv[3]==='coverage'){file_put_contents($argv[2],serialize(xdebug_get_code_coverage()));xdebug_stop_code_coverage();}
});
require $argv[1].'tests/remaster/bootstrap.php';
$root=FUEL_TEST_TMP.'crypt-readonly/';mkdir($root.'config',0700,true);
$path=$root.'config/crypt.php';$original='<?php return [];';file_put_contents($path,$original);chmod($path,0400);
\Config::load('crypt',true);\Config::set('crypt',[]);
(new ReflectionProperty(\Finder::class,'instance'))->setValue(null,\Finder::forge([$root,COREPATH]));
require COREPATH.'classes/crypt.php';
\Fuel\Core\Crypt::_init();
$GLOBALS['crypt_lifecycle_after_init']=true;

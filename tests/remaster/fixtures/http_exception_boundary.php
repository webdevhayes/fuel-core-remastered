<?php
$mode=$argv[1];$coverage=$argv[2];$active=$argv[3]==='coverage';
if($active){xdebug_start_code_coverage(XDEBUG_CC_UNUSED);register_shutdown_function(static function()use($coverage){file_put_contents($coverage,serialize(xdebug_get_code_coverage()));xdebug_stop_code_coverage();});}
require dirname(__DIR__).'/bootstrap.php';
if($mode==='markdown-missing'){
    foreach(spl_autoload_functions() as $loader){if(is_array($loader) && $loader[0] instanceof Composer\Autoload\ClassLoader)spl_autoload_unregister($loader);}
    require COREPATH.'classes/markdown.php';
    try{Fuel\Core\Markdown::_init();}catch(FuelException $error){echo $error->getMessage();}
    exit;
}
if($mode==='cli'){(new HttpBadRequestException('request details'))->handle();}
Fuel::$is_cli=false;$_SERVER['HTTP_ACCEPT']='application/problem+json';
if($mode==='json'){
    Config::set('errors.problem_details.enabled',true);ob_start();echo 'discard outer buffer';ob_start();echo 'discard inner buffer';
    (new HttpNoAccessException('secret details'))->handle();
}else{
    Config::set('errors.problem_details.enabled',false);$root=FUEL_TEST_TMP.'http-views/';mkdir($root.'views',0700,true);file_put_contents($root.'views/400.php','Bad request: <?= $message ?>');Finder::instance()->add_path($root,-1);
    (new HttpBadRequestException('request details'))->handle();
}

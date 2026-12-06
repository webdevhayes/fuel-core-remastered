<?php
error_reporting(E_ALL);
if($argv[3]==='coverage') { xdebug_start_code_coverage(XDEBUG_CC_UNUSED); }
// Load the real minimal production dependencies with no optional PHP extension
// configuration. Both constructors must reject absent cURL/SOAP before IO.
require $argv[1].'classes/fuel.php';
class_alias(Fuel\Core\FuelException::class,'FuelException');
require $argv[1].'classes/httpexception.php';
require $argv[1].'classes/httpexceptions.php';
class_alias(Fuel\Core\HttpNotFoundException::class,'HttpNotFoundException');
spl_autoload_register(static function($class) {
    $qualified="Fuel".chr(92)."Core".chr(92).$class;
    if(class_exists($qualified,false)) { class_alias($qualified,$class); }
});
require $argv[1].'classes/request/driver.php';
class_alias(Fuel\Core\Request_Driver::class,'Request_Driver');
require $argv[1].'classes/request/curl.php';
require $argv[1].'classes/request/soap.php';
$result=['curl_available'=>function_exists('curl_init'),'soap_available'=>class_exists('SoapClient')];
foreach(['curl'=>Fuel\Core\Request_Curl::class,'soap'=>Fuel\Core\Request_Soap::class] as $name=>$class) {
    try { new $class('http://127.0.0.1:1',[]); }
    catch(Throwable $error) { $result[$name.'_exception']=get_class($error); $result[$name.'_message']=$error->getMessage(); }
}
if($argv[3]==='coverage') { file_put_contents($argv[2],serialize(xdebug_get_code_coverage())); xdebug_stop_code_coverage(); }
echo json_encode($result,JSON_THROW_ON_ERROR);

<?php
if(getenv('SMALL_API_COVERAGE')==='coverage')xdebug_start_code_coverage(XDEBUG_CC_UNUSED|XDEBUG_CC_DEAD_CODE);
register_shutdown_function(static function(){if(getenv('SMALL_API_COVERAGE')==='coverage')file_put_contents(getenv('SMALL_API_REPORT'),serialize(xdebug_get_code_coverage()));});
require getenv('SMALL_API_CORE').'tests/remaster/bootstrap.php';Fuel::$is_cli=false;Config::set('cookie.same_site',null);Cookie::_init();
$result=[];$result['plain']=Cookie::set('small_plain',static fn()=>'plain',60,'/',null,false,true);
$result['modern']=Cookie::set('small_modern','modern',60,'/scope',null,true,true,'Strict');
$_COOKIE['small_delete']='present';$result['delete']=Cookie::delete('small_delete','/',null,false,true,'Lax');$result['removed']=!isset($_COOKIE['small_delete']);
header('Content-Type: application/json');echo json_encode($result,JSON_THROW_ON_ERROR);
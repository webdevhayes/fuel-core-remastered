<?php
$mode=$argv[1];$coverage=$argv[2];$active=$argv[3]==='coverage';
if($active)xdebug_start_code_coverage(XDEBUG_CC_UNUSED);
require dirname(__DIR__).'/bootstrap.php';
$endpoint=stream_socket_server('tcp://127.0.0.1:0',$errno,$error,STREAM_SERVER_BIND);
if(!is_resource($endpoint))throw new RuntimeException('Unable to reserve an unavailable Memcached endpoint: '.$error);
$address=stream_socket_get_name($endpoint,false);$port=(int)substr(strrchr($address,':'),1);
$servers=[['host'=>'127.0.0.1','port'=>$port,'weight'=>1]];
Config::set('config.memcached',['servers'=>$servers]);
$settings=require COREPATH.'config/session.php';$settings['memcached']=['cookie_name'=>'coverage_unavailable_memcached','servers'=>$servers];
$session=new Session_Memcached($settings);
$result=['extension_available'=>class_exists('Memcached',false)];
try{$session->start();throw new RuntimeException('A missing extension or bound non-listening endpoint must not start a session');}
catch(FuelException $error){$result['session_exception']=get_class($error);$result['session_message']=$error->getMessage();$result['session_state']=$session->get_state();}
try{class_exists('Config_Memcached');throw new RuntimeException('A missing extension or bound non-listening endpoint must not initialize configuration storage');}
catch(FuelException $error){$result['config_exception']=get_class($error);$result['config_message']=$error->getMessage();}
fclose($endpoint);
if($active){file_put_contents($coverage,serialize(xdebug_get_code_coverage()));xdebug_stop_code_coverage();}
echo json_encode($result,JSON_THROW_ON_ERROR);

<?php
if($argv[4]==='coverage')xdebug_start_code_coverage(XDEBUG_CC_UNUSED|XDEBUG_CC_DEAD_CODE);
if($argv[3]==='missing-curl'){
    require $argv[1].'classes/fuel.php';class_alias(Fuel\Core\FuelException::class,'FuelException');require $argv[1].'classes/agent.php';
    $class=new ReflectionClass(Fuel\Core\Agent::class);$config=$class->getDefaultProperties()['defaults'];$config['browscap']['method']='curl';$config['browscap']['url']='https://example.test/browscap';$class->getProperty('config')->setValue(null,$config);
    $result=['curl'=>extension_loaded('curl')];try{$class->getMethod('download_browscap')->invoke(null);}catch(FuelException $e){$result['message']=$e->getMessage();}
}else{
    require $argv[1].'tests/remaster/bootstrap.php';Config::load('agent',true);$config=require COREPATH.'config/agent.php';$config['browscap']['method']='curl';Config::set('agent',$config);$_SERVER['HTTP_USER_AGENT']='RemasterBrowser/1.5';Agent::_init();$result=['browser'=>Agent::browser(),'mobile'=>Agent::is_mobiledevice()];
}
if($argv[4]==='coverage'){file_put_contents($argv[2],serialize(xdebug_get_code_coverage()));xdebug_stop_code_coverage();}echo json_encode($result,JSON_THROW_ON_ERROR);
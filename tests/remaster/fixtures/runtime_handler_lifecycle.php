<?php
$core=$argv[1]??getenv('RUNTIME_CORE'); $report=$argv[2]??getenv('RUNTIME_REPORT'); $scenario=$argv[3]??$_GET['scenario'];
if(($argv[4]??getenv('RUNTIME_COVERAGE'))==='coverage') xdebug_start_code_coverage(XDEBUG_CC_UNUSED|XDEBUG_CC_DEAD_CODE);
$capture=static function() use($report) { if(function_exists('xdebug_get_code_coverage')) file_put_contents($report.'.coverage',serialize(xdebug_get_code_coverage())); };
register_shutdown_function($capture);
require $core.'tests/remaster/bootstrap.php';
Config::set('log_threshold',0); Config::set('errors.continue_on',[E_USER_NOTICE,E_USER_WARNING]); Config::set('cli_backtrace',true);
Config::set('ob_callback',static function($output) use($capture){$capture();return $output;});
$result=[];
switch($scenario) {
case 'web-agent-refresh':try{Agent::refresh_browscap();}catch(FuelException $e){echo $e->getMessage();}break;
case 'web-fuel': case 'web-fuel-fragment': case 'web-fuel-json':
    Fuel::init(['locale'=>'C','default_timezone'=>'UTC','base_url'=>null,'profiling'=>true,'log_profile_data'=>true]);
    $result['url']=Config::get('base_url'); $result['cli']=Fuel::$is_cli;
    if($scenario==='web-fuel-json') {header('Content-Type: application/json');echo '{"ok":true}';}
    elseif($scenario==='web-fuel') echo '<html><body>runtime body</body></html>';
    else echo 'runtime fragment';
    Fuel::finish(); break;
case 'profiler':
    Profiler::reset(); $result['empty']=Profiler::output();
    Config::set('db.fixture',['type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:']]);
    Profiler::init(); Profiler::mark_memory('value','marker');Profiler::console('console marker');
    $result['started']=Profiler::start('fixture','SELECT <value>',[['file'=>__FILE__,'line'=>1]]);Profiler::stop('done');
    $result['queries']=Profiler::output(true)['queries'];$result['sql']=(new ReflectionProperty(Profiler::class,'profiler'))->getValue()->queries[0]['sql']; $result['totals']=count(Profiler::app_total());
    Profiler::delete();Profiler::reset();break;
case 'always-load':
    Fuel::always_load(['classes'=>['Remaster_Fixture'],'config'=>['upload','form'=>'runtime_form'],'language'=>['validation','upload'=>'runtime_upload']]);
    $result['config']=is_array(Config::get('runtime_form'));$result['language']=is_array(Lang::get('runtime_upload'));
    try {Fuel::always_load(['classes'=>['Unknown_Runtime_Class']]);}catch(FuelException $e){$result['missing']=str_contains($e->getMessage(),'Unknown_Runtime_Class');}
    $file=FUEL_TEST_TMP.'tmp/runtime-load.php';file_put_contents($file,'<?php return 42;');$result['load']=Fuel::load($file);
    break;
case 'web-fallback': case 'web-fallback-fatal':
    Fuel::$is_cli=false; $finder=Finder::forge([FUEL_TEST_TMP.'tmp/']);(new ReflectionProperty(Finder::class,'instance'))->setValue(null,$finder);
    Errorhandler::exception_handler(new ErrorException('fallback message',0,$scenario==='web-fallback'?E_USER_NOTICE:E_ERROR,__FILE__,__LINE__)); break;
case 'production-problem': Fuel::$env=Fuel::PRODUCTION;
case 'problem-buffer':
    Fuel::$is_cli=false; Config::set('errors.problem_details.enabled',true);$_SERVER['HTTP_ACCEPT']='application/problem+json'; ob_start();echo 'private buffered';Errorhandler::exception_handler(new Exception('hidden'));break;
case 'shutdown-return':
    Errorhandler::$fatal_levels=[E_USER_NOTICE]; trigger_error('custom fatal notice',E_USER_NOTICE);Errorhandler::shutdown_handler();break;
case 'fuel-log':
    Fuel::init(['locale'=>'C','default_timezone'=>'UTC','profiling'=>true,'log_profile_data'=>true]);Fuel::finish();$result['logs']=count(glob(FUEL_TEST_TMP.'logs/*/*/*profiler*'));break;
case 'fuel':
    Event::register('app_created',static function()use(&$result){$result['event']=true;});
    Fuel::init(['locale'=>'C','default_timezone'=>'UTC','caching'=>true,'profiling'=>true]);
    $result['initialized']=Fuel::$initialized; $result['locale']=Fuel::$locale;
    try {Fuel::init([]);} catch(FuelException $e){$result['repeat']=$e->getMessage();}
    Fuel::finish();
    $result['clean']=Fuel::clean_path(COREPATH.'classes/fuel.php');
    $result['value']=Fuel::value(static fn()=>5);
    break;
case 'locale':
    try {Fuel::init(['locale'=>'not-a-real-locale','default_timezone'=>'UTC']);}catch(PHPErrorException $e){$result['message']=$e->getMessage();}
    break;
case 'timezone':
    set_error_handler(['Errorhandler','error_handler']);
    try {Fuel::init(['locale'=>'C','default_timezone'=>'not-a-timezone']);}catch(PHPErrorException $e){$result['timezone']=date_default_timezone_get();}
    restore_error_handler(); break;
case 'recover':
    Errorhandler::_init(); Errorhandler::shutdown_handler();
    $result['silenced']=null; $old=error_reporting(0); $result['silenced']=Errorhandler::error_handler(E_WARNING,'silent',__FILE__,__LINE__);error_reporting($old);
    try {Errorhandler::error_handler(E_USER_ERROR,'fatal error',__FILE__,__LINE__);}catch(PhpErrorException $e){$result['fatal']=$e->getMessage();}
    $result['handled']=Errorhandler::exception_handler(new class extends Exception {function handle(){return 'handled';}});
    Errorhandler::error_handler(E_USER_NOTICE,'recoverable notice',__FILE__,__LINE__);
    Fuel::$env=Fuel::PRODUCTION; (new PhpErrorException('production suppressed',E_USER_NOTICE,0,__FILE__,__LINE__))->recover();
    Fuel::$env=Fuel::TEST; Config::set('errors.throttle',0); PhpErrorException::$count=1; (new PhpErrorException('throttled',E_USER_NOTICE,E_USER_NOTICE,__FILE__,__LINE__))->recover();
    $result['count']=PhpErrorException::$count;
    $result['cache']=count(Errorhandler::$non_fatal_cache);
    Errorhandler::notice('test hidden'); Fuel::$is_test=false; Config::set('errors.notices',true);
    call_user_func(static function(){Errorhandler::notice('visible notice');});
    Config::set('errors.notices',false); PhpErrorException::$count=0; Config::set('errors.throttle',10);
    call_user_func(static function(){Errorhandler::notice('recover notice');});
    Fuel::$env=Fuel::PRODUCTION; Errorhandler::notice('production hidden');
    break;
case 'prepare':
    $method=new ReflectionMethod(Errorhandler::class,'prepare_exception');
    $e=new ErrorException('prepared',0,E_USER_NOTICE,__FILE__,__LINE__);
    $trace=new ReflectionProperty(Exception::class,'trace'); $trace->setValue($e,[['function'=>'internal'],['file'=>COREPATH.'classes/error.php'],['file'=>__FILE__,'line'=>1]]);
    $result=$method->invoke(null,$e,false); $result=['severity'=>$result['severity'],'trace'=>count($result['backtrace']),'path'=>$result['orig_filepath']];
    $soap=new SoapFault('Client','soap message',null,(object)['ExceptionDetail'=>(object)['Type'=>'FixtureType','StackTrace'=>"one\r\ntwo\rthree"]]);
    $result['soap']=$method->invoke(null,$soap,false)['soap'];
    $result['emptysoap']=$method->invoke(null,new SoapFault('Server','empty'),false)['soap'];
    $method->invoke(null,new Database_Exception('database',1,null,'42S02'),false);
    break;
case 'invalid': Errorhandler::exception_handler('bad'); break;
case 'cli-fatal': ob_start(); Errorhandler::exception_handler(new Error('runtime fatal'));break;
case 'production-cli': Fuel::$env=Fuel::PRODUCTION; Errorhandler::exception_handler(new Exception('production fatal'));break;
case 'shutdown': class_exists('Log'); class_exists('Cli'); register_shutdown_function(['Errorhandler','shutdown_handler']); ob_start(Config::get('ob_callback')); trigger_error('shutdown fatal',E_USER_ERROR); break;
case 'shutdown-production': class_exists('Log'); class_exists('Cli'); Fuel::$env=Fuel::PRODUCTION; register_shutdown_function(['Errorhandler','shutdown_handler']);ob_start(Config::get('ob_callback'));trigger_error('shutdown production',E_USER_ERROR);break;
case 'web-recover': Fuel::$is_cli=false; Errorhandler::exception_handler(new ErrorException('web warning',0,E_USER_NOTICE,__FILE__,__LINE__)); $result['cache']=count(Errorhandler::$non_fatal_cache);break;
case 'web-fatal': Fuel::$is_cli=false; Errorhandler::exception_handler(new Exception('web fatal'));break;
case 'web-production': Fuel::$is_cli=false; Fuel::$env=Fuel::PRODUCTION;Errorhandler::exception_handler(new Exception('web production'));break;
case 'web-problem': Fuel::$is_cli=false; Config::set('errors.problem_details.enabled',true); $_SERVER['HTTP_ACCEPT']='application/problem+json'; Errorhandler::exception_handler(new Exception('private details'));break;
default: throw new RuntimeException('Unknown scenario');
}
file_put_contents($report.'.result',json_encode($result,JSON_THROW_ON_ERROR));
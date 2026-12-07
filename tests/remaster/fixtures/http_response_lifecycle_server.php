<?php
$coverageMode=getenv('FUEL_HTTP_LIFECYCLE_COVERAGE')==='1';
if($coverageMode) { xdebug_start_code_coverage(XDEBUG_CC_UNUSED); }
$token=$_SERVER['HTTP_X_COVERAGE_TOKEN']??'';
if($coverageMode) {
    register_shutdown_function(static function() use($token) {
        file_put_contents(getenv('FUEL_HTTP_LIFECYCLE_REPORTS').'/'.$token.'.coverage',serialize(xdebug_get_code_coverage()));
        xdebug_stop_code_coverage();
    });
}
require getenv('FUEL_HTTP_LIFECYCLE_CORE').'tests/remaster/bootstrap.php';
Fuel::$is_cli=false;
$base='http://'.$_SERVER['HTTP_HOST'].'/';
Config::set('base_url',$base);
$request=Request::forge('current',false);
Request::active($request);
$case=$_GET['case']??'headers';
if($case==='headers') {
    $response=Response::forge('payload',201,['X-Lifecycle'=>'yes']);
    $response->set_headers(['X-Other'=>'value']);
    $response->set_header('X-Replace','old')->set_header('X-Replace','new');
    $response->headers[]='X-Raw: raw';
    $response->set_header('Set-Cookie','first=1',false)->set_header('Set-Cookie','second=2',false);
    $response->send(true);
} elseif($case==='fcgi') {
    $_SERVER['FCGI_SERVER_VERSION']='fixture';
    Response::forge('fcgi',202)->send(true);
} elseif($case==='sent') {
    echo 'prefix:'; flush();
    echo json_encode(Response::forge()->send_headers());
} elseif($case==='absolute') { Response::redirect($base.'target'); }
elseif($case==='relative') { Response::redirect('target','refresh',303); }
elseif($case==='empty') { Response::redirect(''); }
elseif($case==='wildcard') { Response::redirect('*'); }
elseif($case==='unknown') { Response::redirect('target','unsupported'); echo 'no redirect'; }
elseif($case==='back') { Response::redirect_back('fallback'); }
elseif($case==='loop') {
    try { Response::redirect_back('current'); }
    catch(RuntimeException $error) { Response::forge($error->getMessage(),409)->send(true); }
}

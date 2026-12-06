<?php
error_reporting(E_ALL);
if ($argv[4] === 'coverage') { xdebug_start_code_coverage(XDEBUG_CC_UNUSED); }
require $argv[1].'tests/remaster/bootstrap.php';
$result=[];
if ($argv[3] === 'mongo-missing') {
    $result['mongo_available']=class_exists('Mongo');
    try { new Mongo_Db(['hostname'=>'localhost','database'=>'missing']); }
    catch(Throwable $error) { $result['exception']=get_class($error); $result['message']=$error->getMessage(); }
} elseif ($argv[3] === 'ftp-missing') {
    require __DIR__.'/ftp_lifecycle_boundary.php';
    $result['ssl_available']=function_exists('ftp_ssl_connect');
    $result['chmod_available']=function_exists('ftp_chmod');
    $ssl=Ftp::forge(['ssl_mode'=>true],false);
    try { $ssl->connect(); }
    catch(Throwable $error) { $result['ssl_exception']=get_class($error); $result['ssl_message']=$error->getMessage(); }
    $ftp=Ftp::forge([]);
    $result['chmod_result']=$ftp->chmod('/remote',0600);
    (new ReflectionProperty($ftp,'_debug'))->setValue($ftp,true);
    try { $ftp->chmod('/remote',0600); }
    catch(Throwable $error) { $result['chmod_exception']=get_class($error); $result['chmod_message']=$error->getMessage(); }
    finally { (new ReflectionProperty($ftp,'_debug'))->setValue($ftp,false); }
} else { throw new InvalidArgumentException('Unknown network capability scenario.'); }
if ($argv[4] === 'coverage') { file_put_contents($argv[2],serialize(xdebug_get_code_coverage())); xdebug_stop_code_coverage(); }
echo json_encode($result,JSON_THROW_ON_ERROR);

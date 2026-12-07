<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Runner\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
final class RuntimeHandlerLifecycleCoverageTest extends TestCase
{
    public function testFuelRemainsAStaticOnlyFacade():void
    {
        $class=new \ReflectionClass(\Fuel::class);
        self::assertFalse($class->isInstantiable());
        $instance=$class->newInstanceWithoutConstructor();
        $before=\Fuel::$initialized;
        $class->getConstructor()->invoke($instance);
        self::assertSame($before,\Fuel::$initialized);
    }
    #[DataProvider('scenarios')]
    public function testIsolatedRuntimeLifecycle(string $scenario,int $exit,string $text,?array $expected):void
    {
        $report=FUEL_TEST_TMP.'runtime-'.bin2hex(random_bytes(6)); $active=CodeCoverage::instance()->isActive();
        $process=proc_open([PHP_BINARY,'-d','pcov.enabled=0','-d','display_errors=stderr',__DIR__.'/fixtures/runtime_handler_lifecycle.php',COREPATH,$report,$scenario,$active?'coverage':'plain'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        self::assertIsResource($process);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($process);
        if($active){$raw=unserialize(file_get_contents($report.'.coverage'),['allowed_classes'=>false]);CodeCoverage::instance()->codeCoverage()->append(RawCodeCoverageData::fromLineCoverage($raw),self::class.'::'.$scenario);unlink($report.'.coverage');}
        self::assertSame($exit,$status,$err.' '.$out);
        if($text!=='')self::assertStringContainsString($text,$out);
        if($expected!==null){self::assertSame('',$err);$result=json_decode(file_get_contents($report.'.result'),true,512,JSON_THROW_ON_ERROR);foreach($expected as $key=>$value)self::assertSame($value,$result[$key],$key);unlink($report.'.result');}
    }
    public function testWebInitializationAndProfilerResponsesUseLoopbackRuntime():void
    {
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);self::assertIsResource($socket);$address=stream_socket_get_name($socket,false);fclose($socket);
        $report=FUEL_TEST_TMP.'web-runtime-'.bin2hex(random_bytes(6));$active=CodeCoverage::instance()->isActive();
        $environment=getenv();$environment['RUNTIME_CORE']=COREPATH;$environment['RUNTIME_REPORT']=$report;$environment['RUNTIME_COVERAGE']=$active?'coverage':'plain';
        $process=proc_open([PHP_BINARY,'-d','pcov.enabled=0','-S',$address,__DIR__.'/fixtures/runtime_handler_lifecycle.php'],[1=>['file',$report.'.log','a'],2=>['file',$report.'.log','a']],$pipes,null,$environment);
        self::assertIsResource($process);
        try {
            $ready=false;for($attempt=0;$attempt<100;$attempt++){if($probe=@stream_socket_client('tcp://'.$address,$errno,$error,0.05)){fclose($probe);$ready=true;break;}usleep(10000);}self::assertTrue($ready);
            foreach(['web-fuel','web-fuel-fragment','web-fuel-json'] as $scenario){
                $context=stream_context_create(['http'=>['header'=>"Accept-Encoding: gzip\r\nX-Requested-With: XMLHttpRequest\r\n",'timeout'=>3]]);
                $body=file_get_contents('http://'.$address.'/?scenario='.$scenario,false,$context);self::assertIsString($body);
                self::assertStringContainsString($scenario==='web-fuel-json'?'"ok":true':'runtime',$body);
                $result=json_decode(file_get_contents($report.'.result'),true,512,JSON_THROW_ON_ERROR);self::assertFalse($result['cli']);self::assertSame('http://'.$address.'/',$result['url']);
                if($active){$raw=unserialize(file_get_contents($report.'.coverage'),['allowed_classes'=>false]);CodeCoverage::instance()->codeCoverage()->append(RawCodeCoverageData::fromLineCoverage($raw),self::class.'::'.$scenario);}
            }
            $body=file_get_contents('http://'.$address.'/?scenario=web-agent-refresh');self::assertStringContainsString('CLI or deployment job',$body);
            if($active){$raw=unserialize(file_get_contents($report.'.coverage'),['allowed_classes'=>false]);CodeCoverage::instance()->codeCoverage()->append(RawCodeCoverageData::fromLineCoverage($raw),self::class.'::web-agent-refresh');}
        }finally{proc_terminate($process);proc_close($process);foreach(glob($report.'.*') as $file)unlink($file);}
    }
    public static function scenarios():array
    {return [
        ['fuel-log',0,'',[]],
        ['profiler',0,'',['empty'=>'','started'=>true,'totals'=>2,'sql'=>'SELECT &lt;value&gt;']],
        ['always-load',0,'',['config'=>true,'language'=>true,'missing'=>true,'load'=>42]],
        ['web-fallback',0,'could not be found',[]],['web-fallback-fatal',0,'fallback message',null],
        ['production-problem',1,'Internal Server Error',null],['problem-buffer',1,'Internal Server Error',null],
        ['shutdown-return',1,'custom fatal notice',null],
        ['fuel',0,'',['event'=>true,'initialized'=>true,'locale'=>'C','value'=>5,'repeat'=>"You can't initialize Fuel more than once.",'clean'=>'COREPATH/classes/fuel.php']],
        ['locale',0,'',['message'=>'The configured locale(s) "not-a-real-locale" can not be found on your system.']],
        ['timezone',0,'',['timezone'=>'UTC']],
        ['recover',0,'recoverable notice',['silenced'=>true,'fatal'=>'fatal error','handled'=>'handled','count'=>2,'cache'=>1]],
        ['prepare',0,'',['severity'=>'User Notice','trace'=>1]],
        ['invalid',0,'neither an Error or an Exception',null],
        ['cli-fatal',1,'runtime fatal',null],['production-cli',1,'production fatal',null],
        ['shutdown',1,'shutdown fatal',null],['shutdown-production',1,'shutdown production',null],
        ['web-recover',0,'web warning',['cache'=>1]],['web-fatal',0,'web fatal',null],
        ['web-production',0,'Oops!',null],['web-problem',1,'Internal Server Error',null],
    ];}
}
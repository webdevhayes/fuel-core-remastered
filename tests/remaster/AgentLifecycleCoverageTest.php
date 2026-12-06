<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\AgentLifecycleBoundary as Boundary;
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AgentLifecycleCoverageTest extends TestCase
{
    private function configure(array $changes=[]):void
    {
        \Config::load('agent',true);$config=require COREPATH.'config/agent.php';$config['cache']['identifier']='agent.lifecycle.'.bin2hex(random_bytes(6));\Config::set('agent',array_replace_recursive($config,$changes));\Agent::_init();
    }
    private function download():string{return (new \ReflectionMethod(\Agent::class,'download_browscap'))->invoke(null);}
    public function testRemoteDownloadForwardsTlsBoundsProxyAndCertificateOptions():void
    {
        require __DIR__.'/fixtures/agent_lifecycle_curl_boundary.php';
        $ca=FUEL_TEST_TMP.'tmp/ca.pem';file_put_contents($ca,'fixture certificate');
        $this->configure(['browscap'=>['method'=>'curl','url'=>'https://example.test/browscap','ca_file'=>$ca,'proxy'=>['host'=>'127.0.0.1','port'=>8080,'auth'=>'ntlm','username'=>'user','password'=>'pass']]]);
        self::assertSame(Boundary::$body,$this->download());$options=Boundary::$options;
        self::assertTrue($options[CURLOPT_SSL_VERIFYPEER]);self::assertSame(2,$options[CURLOPT_SSL_VERIFYHOST]);self::assertFalse($options[CURLOPT_FOLLOWLOCATION]);self::assertSame('127.0.0.1',$options[CURLOPT_PROXY]);self::assertSame(CURLAUTH_NTLM,$options[CURLOPT_PROXYAUTH]);self::assertSame('user:pass',$options[CURLOPT_PROXYUSERPWD]);self::assertSame($ca,$options[CURLOPT_CAINFO]);
    }
    #[DataProvider('downloadFailures')]
    public function testDownloadBoundaryFailuresPropagateKnownErrors(string $scenario,string $message):void
    {
        require __DIR__.'/fixtures/agent_lifecycle_curl_boundary.php';$changes=['method'=>'curl','url'=>'https://example.test/browscap'];
        if($scenario==='configure')Boundary::$configure=false;
        if($scenario==='transfer')Boundary::$success=false;
        if($scenario==='status')Boundary::$status=302;
        if($scenario==='oversize')$changes['max_bytes']=1;
        if($scenario==='certificate')$changes['ca_file']=FUEL_TEST_TMP.'missing.pem';
        if($scenario==='proxy')$changes['proxy']=['host'=>'127.0.0.1','port'=>8080,'auth'=>'basic','username'=>'','password'=>''];
        $this->configure(['browscap'=>$changes]);$this->expectException(\FuelException::class);$this->expectExceptionMessage($message);$this->download();
    }
    public static function downloadFailures():array{return [['configure','configure'],['transfer','transfer failed'],['status','HTTP 302'],['oversize','exceeds max_bytes'],['certificate','certificate bundle'],['proxy','requires configured credentials']];}
    #[DataProvider('invalidSettings')]
    public function testConfigurationNormalizesLegacyInvalidSettings(array $changes,string $section,string $setting,$expected):void
    {
        $this->configure($changes);$config=(new \ReflectionProperty(\Agent::class,'config'))->getValue();self::assertSame($expected,$config[$section][$setting]);
    }
    public static function invalidSettings():array
    {
        $defaults=(new \ReflectionClass(\Fuel\Core\Agent::class))->getDefaultProperties()['defaults'];
        return [[['browscap'=>false],'browscap','enabled',$defaults['browscap']['enabled']],[['cache'=>false],'cache','driver',$defaults['cache']['driver']],[['browscap'=>['enabled'=>'yes','url'=>false,'file'=>false,'method'=>false]],'browscap','method',$defaults['browscap']['method']],[['cache'=>['driver'=>false,'expiry'=>1,'identifier'=>false]],'cache','expiry',$defaults['cache']['expiry']]];
    }
    public function testAccessorsReturnActualLoadedBrowserProperties():void
    {
        $_SERVER['HTTP_USER_AGENT']='RemasterBrowser/1.5';$_SERVER['HTTP_ACCEPT_LANGUAGE']='en-US,en;q=0.8';$_SERVER['HTTP_ACCEPT_CHARSET']='utf-8;q=1';
        $this->configure(['browscap'=>['enabled'=>true,'method'=>'local','file'=>__DIR__.'/fixtures/browscap.ini']]);\Agent::refresh_browscap();\Agent::_init();
        self::assertFalse(\Agent::is_robot());self::assertTrue(\Agent::is_mobiledevice());self::assertTrue(\Agent::accepts_language('EN-US'));self::assertTrue(\Agent::accepts_charset('UTF-8'));self::assertIsArray(\Agent::properties());
        $this->expectException(\TypeError::class);\Agent::property([]);
    }
    #[DataProvider('boundedSettings')]
    public function testResourceBoundsRejectInvalidConfiguration(string $setting,$value,string $message):void
    {
        $this->expectException(\FuelException::class);$this->expectExceptionMessage($message);$this->configure(['browscap'=>[$setting=>$value]]);
    }
    public static function boundedSettings():array{return [['allow_request_downloads','yes','boolean'],['timeout',0,'bounds'],['max_bytes',0,'bounded integer']];}
    public function testEmptyAndUnsupportedLocalSourcesFailBeforeTransport():void
    {
        $file=FUEL_TEST_TMP.'tmp/empty-browscap.ini';file_put_contents($file,'');$this->configure(['browscap'=>['method'=>'local','file'=>$file]]);
        try{$this->download();self::fail('empty database accepted');}catch(\FuelException $e){self::assertStringContainsString('empty',$e->getMessage());}
        $this->configure(['browscap'=>['method'=>'unknown']]);$this->expectException(\FuelException::class);$this->expectExceptionMessage('Unsupported');$this->download();
    }
    public function testEmptyUserAgentUsesDefaultsWithoutDownload():void
    {
        $_SERVER['HTTP_USER_AGENT']='';$this->configure();self::assertSame('unknown',\Agent::platform());
    }
    #[DataProvider('runtimeCapabilities')]
    public function testActualRuntimeCapabilityModes(string $mode,array $expected):void
    {
        $active=\PHPUnit\Runner\CodeCoverage::instance()->isActive();$report=FUEL_TEST_TMP.'tmp/agent-capability-'.bin2hex(random_bytes(6));$command=[PHP_BINARY];
        if($mode==='missing-curl'){$command[]='-n';if($active){$modules=glob(ini_get('extension_dir').'/*xdebug*.'.PHP_SHLIB_SUFFIX);self::assertNotEmpty($modules);$command[]='-d';$command[]='zend_extension='.$modules[0];}}
        else{$command[]='-d';$command[]='pcov.enabled=0';$command[]='-d';$command[]='browscap='.__DIR__.'/fixtures/browscap.ini';}
        $command=array_merge($command,[__DIR__.'/fixtures/agent_lifecycle_capabilities.php',COREPATH,$report,$mode,$active?'coverage':'plain']);$process=proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes);self::assertIsResource($process);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);self::assertSame(0,proc_close($process),$err);self::assertSame('',$err);self::assertSame($expected,json_decode($out,true,512,JSON_THROW_ON_ERROR));
        if($active){$raw=unserialize(file_get_contents($report),['allowed_classes'=>false]);\PHPUnit\Runner\CodeCoverage::instance()->codeCoverage()->append(\SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData::fromLineCoverage($raw),self::class.'::'.$mode);unlink($report);}
    }
    public static function runtimeCapabilities():array{return [['missing-curl',['curl'=>false,'message'=>'The cURL extension is required for remote browscap refresh.']],['native',['browser'=>'Remaster Browser','mobile'=>'1']]];}
    public function testLegacyCurlProtocolOptionAndIniEntryBound():void
    {
        require __DIR__.'/fixtures/agent_lifecycle_curl_boundary.php';Boundary::$legacyProtocol=true;
        $this->configure(['browscap'=>['method'=>'curl','url'=>'https://example.test/browscap']]);self::assertSame(Boundary::$body,$this->download());self::assertSame(CURLPROTO_HTTPS,Boundary::$options[CURLOPT_PROTOCOLS]);
        $this->configure(['browscap'=>['max_entries'=>1]]);$this->expectException(\FuelException::class);$this->expectExceptionMessage('exceeds max_entries');(new \ReflectionMethod(\Agent::class,'compile_browscap'))->invoke(null,"[DefaultProperties]\nBrowser=Default\n[one]\nBrowser=One\n[two]\nBrowser=Two\n");
    }
    #[DataProvider('invalidIni')]
    public function testMalformedBrowscapSectionsAreRejected(string $ini):void
    {
        $this->configure();$this->expectException(\FuelException::class);(new \ReflectionMethod(\Agent::class,'compile_browscap'))->invoke(null,$ini);
    }
    public static function invalidIni():array{return [[''],["[DefaultProperties]\nBrowser=Default\n[empty]\n"],["[DefaultProperties]\nBrowser=Default\n[record]\nproperty[]=array\n"],["[DefaultProperties]\nBrowser=Default\n"]];}
}
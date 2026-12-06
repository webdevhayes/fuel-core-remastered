<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/fixtures/http_driver_lifecycle_soap_boundary.php';

final class HttpDriverLifecycleCoverageTest extends TestCase
{
    private $process;
    private array $pipes=[];
    private string $url;
    private $baseUrl;
    protected function setUp(): void
    {
        $this->baseUrl=\Config::get('base_url');
        $this->process=proc_open([PHP_BINARY,__DIR__.'/fixtures/http_driver_lifecycle_server.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$this->pipes);
        self::assertIsResource($this->process);
        stream_set_timeout($this->pipes[1],3);
        $address=trim(fgets($this->pipes[1])?:'');
        self::assertMatchesRegularExpression('/^127\.0\.0\.1:\d+$/',$address);
        $this->url='http://'.$address;
    }
    protected function tearDown(): void
    {
        \Config::set('base_url',$this->baseUrl);
        if(is_resource($this->process)) { proc_terminate($this->process); foreach($this->pipes as $pipe) { fclose($pipe); } proc_close($this->process); }
    }
    private function driver(string $path='/echo',?string $method=null,array $options=[]): \Fuel\Core\Request_Curl
    {
        return \Request_Curl::forge($this->url.$path,$options+['options'=>['timeout'=>2]],$method);
    }
    public function testGetParametersDefaultsHeadersAuthenticationAndResourceRestoration(): void
    {
        $driver=$this->driver('/echo','get',['params'=>['default'=>'kept'],'auto_format'=>true,'auth'=>'basic','user'=>'ada','pass'=>'secret']);
        $driver->add_param('person.name','Ada')->add_param(['page'=>2])->set_header('X-Custom','value')->set_header('X-Raw: raw')->set_mime_type('json');
        self::assertSame('GET',$driver->get_method());
        self::assertSame($driver,$driver->execute(['added'=>'yes']));
        $data=$driver->response()->body();
        self::assertSame('GET',$data['method']);
        parse_str(parse_url($data['target'],PHP_URL_QUERY),$query);
        self::assertSame(['default'=>'kept','person'=>['name'=>'Ada'],'page'=>'2','added'=>'yes'],$query);
        self::assertSame('value',$data['headers']['x-custom']);
        self::assertSame('raw',$data['headers']['x-raw']);
        self::assertSame('Basic '.base64_encode('ada:secret'),$data['headers']['authorization']);
        self::assertSame([],$driver->get_headers());
        $driver->execute();
        self::assertSame('/echo?default=kept',$driver->response()->body()['target']);
        self::assertSame(200,$driver->response_info('http_code'));
        self::assertSame('fallback',$driver->response_info('missing','fallback'));
        self::assertArrayHasKey('total_time',$driver->response_info());
    }
    public function testDefaultGetRelativeUrlHeadersAndHeadResponse(): void
    {
        \Config::set('base_url',$this->url.'/');
        $driver=\Request_Curl::forge('echo',['options'=>['CURLOPT_HEADER'=>true,CURLOPT_CONNECTTIMEOUT=>2]]);
        $driver->execute();
        self::assertStringContainsString('"method":"GET"',(string)$driver);
        self::assertSame('yes',$driver->response()->get_header('X-Lifecycle'));
        $head=$this->driver('/echo','head');
        $head->execute();
        self::assertSame('',$head->response()->body());
        self::assertSame('yes',$head->response()->get_header('X-Lifecycle'));
        $redirect=$this->driver('/redirect');
        $redirect->execute();
        self::assertSame(200,$redirect->response()->status);
        self::assertSame('/echo',json_decode($redirect->response()->body(),true,512,JSON_THROW_ON_ERROR)['target']);
    }
    #[DataProvider('bodyEncodings')]
    public function testPostEncodesPayloadAccordingToContentType(string $type,array $input,string $needle): void
    {
        $driver=$this->driver('/echo','post',['auto_format'=>true]);
        $driver->set_header('Content-Type',$type)->set_params($input)->execute();
        $data=$driver->response()->body();
        self::assertSame('POST',$data['method']);
        self::assertStringContainsString($needle,$data['body']);
        self::assertSame($type,$data['headers']['content-type']);
    }
    public static function bodyEncodings(): array
    {
        return [
            ['application/json; charset=utf-8',['name'=>'Ada'],'{"name":"Ada"}'],
            ['application/xml',['person'=>['name'=>'Ada']],'<person>'],
            ['application/xml',['name'=>'Ada','age'=>37],'<name>Ada</name>'],
            ['application/vnd.php.serialized',['name'=>'Ada'],'s:4:"name";s:3:"Ada";'],
            ['text/plain',['name'=>'Ada'],'name=Ada'],
            ['text/csv',[['name'=>'Ada','age'=>37]],'Ada'],
        ];
    }
    #[DataProvider('overrideMethods')]
    public function testPutAndDeleteForwardOverrideHeaderAndRawBody(string $method): void
    {
        $driver=$this->driver('/echo',$method,['auto_format'=>true]);
        $driver->set_header('Content-Type','text/plain')->set_params('raw-body')->execute();
        $data=$driver->response()->body();
        self::assertSame($method,$data['method']);
        self::assertSame('raw-body',$data['body']);
        self::assertSame($method,$data['headers']['x-http-method-override']??null);
    }
    public static function overrideMethods(): array { return [['PUT'],['DELETE']]; }
    public function testMultipartArrayAndRawPostBodiesReachServer(): void
    {
        $driver=$this->driver('/echo','post',['auto_format'=>true]);
        $driver->set_params(['form-data'=>['name'=>'Ada']])->execute();
        self::assertStringContainsString('multipart/form-data',$driver->response()->body()['headers']['content-type']);
        self::assertStringContainsString('Ada',$driver->response()->body()['body']);
        $driver->set_params('raw-post')->execute();
        self::assertSame('raw-post',$driver->response()->body()['body']);
    }
    public function testAutoFormatXmlAndRejectedMimeType(): void
    {
        $driver=$this->driver('/xml',null,['auto_format'=>true]);
        $driver->set_mime_type('application/*')->execute();
        self::assertSame(['name'=>'Ada'],$driver->response()->body());
        $driver->set_mime_type('application/json');
        $this->expectException(\OutOfRangeException::class);
        $driver->execute();
    }
    public function testHttpStatusAndConnectionFailuresPreserveExceptionsAndResetHeaders(): void
    {
        $driver=$this->driver('/status');
        $driver->set_header('X-Request','test');
        try { $driver->execute(); self::fail('HTTP error must throw.'); }
        catch(\Fuel\Core\RequestStatusException $error) { self::assertSame(503,$error->getCode()); self::assertSame('unavailable',$error->getMessage()); }
        self::assertSame([],$driver->get_headers());
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
        $address=stream_socket_get_name($socket,false); fclose($socket);
        $driver=\Request_Curl::forge('http://'.$address,['options'=>['timeout'=>1]]);
        try { $driver->execute(); self::fail('Closed loopback port must fail.'); }
        catch(\Fuel\Core\RequestException $error) { self::assertGreaterThan(0,$error->getCode()); }
        self::assertSame([],$driver->get_headers());
    }
    public function testRequestResponseMimeMatchingSupportsEmptyAndRepeatedDefinitions(): void
    {
        $driver=$this->driver();
        self::assertSame('body',$driver->set_response('body',200,'',[],null)->body());
        self::assertSame('body',$driver->set_response('body',200,'text/plain; charset=utf-8',[],'text/plain,text/plain;q=0.5')->body());
        self::assertSame('body',$driver->set_response('body',200,'text/plain',[],'*/*')->body());
        $driver->set_auto_format(false)->set_mime_type('application/custom');
        self::assertSame(['Accept: application/custom'],$driver->get_headers());
    }
    #[DataProvider('serializedAliases')]
    public function testSerializedResponseSupportsLegacyAndCanonicalMimeAliases(string $alias): void
    {
        $driver=$this->driver('/serialized',null,['auto_format'=>true]);
        $driver->set_mime_type($alias)->execute();
        self::assertSame(['name'=>'Ada'],$driver->response()->body());
    }
    public static function serializedAliases(): array { return [['serialize'],['serialized']]; }    private function soap(bool $trace=true,bool $wsdl=true): array
    {
        $options=['user'=>'ada','pass'=>'secret','trace'=>$trace,'encoding'=>'UTF-8','connection_timeout'=>2,'auto_format'=>true];
        if($wsdl) { $options+=['wsdl'=>'local.wsdl','classmap'=>['Person'=>'stdClass'],'cache_wsdl'=>WSDL_CACHE_NONE]; }
        else { $options+=['location'=>'http://127.0.0.1:1/soap','uri'=>'urn:lifecycle','style'=>SOAP_RPC,'use'=>SOAP_ENCODED]; }
        $driver=\Request_Soap::forge($wsdl?'local.wsdl':'',$options);
        $boundary=new SoapLifecycleBoundary;
        (new \ReflectionProperty($driver,'connection'))->setValue($driver,$boundary);
        return [$driver,$boundary];
    }
    public function testSoapForwardsFunctionParametersHeadersAndResponseMetadata(): void
    {
        [$driver,$boundary]=$this->soap();
        $driver->set_params(['name'=>'Ada'])->set_header('X-Soap','request')->set_mime_type('json')->set_function('greet');
        self::assertSame($driver,$driver->execute(['extra'=>'value']));
        self::assertSame(['greet',['name'=>'Ada','extra'=>'value'],[],['X-Soap: request','Accept: application/json']],$boundary->calls[0]);
        self::assertSame(['name'=>'Ada'],$driver->response()->body());
        self::assertSame(201,$driver->response()->status);
        self::assertSame('yes',$driver->response()->get_header('X-Soap'));
        $options=(new \ReflectionProperty($driver,'options'))->getValue($driver);
        self::assertSame('ada',$options['login']); self::assertSame('secret',$options['password']);
        self::assertTrue($options['exceptions']); self::assertSame(['Person'=>'stdClass'],$options['classmap']);
        $this->expectException(\Fuel\Core\RequestException::class);
        $driver->execute();
    }
    public function testSoapMetadataTraceCookiesLocationAndFaultTranslation(): void
    {
        [$driver,$boundary]=$this->soap();
        self::assertSame(['string greet(string name)'],$driver->get_functions());
        self::assertSame(['struct Person { string name; }'],$driver->get_types());
        self::assertSame('<request />',$driver->get_request_xml());
        self::assertSame('X-Request: yes',$driver->get_request_headers());
        self::assertSame('<response />',$driver->get_response_xml());
        self::assertSame('X-Response: yes',$driver->get_response_headers());
        $driver->set_cookie('session','value'); $driver->set_cookie('session'); $driver->set_location('http://127.0.0.1:1/other');
        self::assertSame([['cookie',['session','value']],['cookie',['session']],['location','http://127.0.0.1:1/other']],$boundary->calls);
        $boundary->fail=true;
        try { $driver->set_function('failure')->execute(); self::fail('SOAP faults must be translated.'); }
        catch(\Fuel\Core\RequestException $error) { self::assertSame('SOAP boundary failure',$error->getMessage()); self::assertInstanceOf(\SoapFault::class,$error->getPrevious()); }
        self::assertSame('',(new \ReflectionProperty($driver,'function'))->getValue($driver));
    }
    #[DataProvider('soapGuardMethods')]
    public function testSoapTraceAndNonWsdlGuardsAreExplicit(string $method,bool $trace,bool $wsdl): void
    {
        [$driver]=$this->soap($trace,$wsdl);
        $this->expectException(\Fuel\Core\RequestException::class);
        $driver->$method();
    }
    public static function soapGuardMethods(): array
    {
        return [['get_request_xml',false,true],['get_request_headers',false,true],['get_response_xml',false,true],['get_response_headers',false,true],['get_functions',true,false],['get_types',true,false]];
    }
    public function testSoapNonWsdlRequiresLocationAndUri(): void
    {
        $this->expectException(\Fuel\Core\RequestException::class);
        \Request_Soap::forge('',[]);
    }
    public function testSoapCreatesAndCachesActualNonNetworkClient(): void
    {
        $driver=\Request_Soap::forge('',['location'=>'http://127.0.0.1:1/original','uri'=>'urn:lifecycle']);
        $method=new \ReflectionMethod($driver,'connection');
        $connection=$method->invoke($driver);
        self::assertInstanceOf(\SoapClient::class,$connection);
        self::assertSame($connection,$method->invoke($driver));
        $driver->set_cookie('session','value'); self::assertArrayHasKey('session',$connection->__getCookies());
        $driver->set_cookie('session'); self::assertSame([],$connection->__getCookies());
        $driver->set_location('http://127.0.0.1:1/new');
        self::assertSame('http://127.0.0.1:1/new',$connection->__setLocation('http://127.0.0.1:1/next'));
    }
    public function testCurlSubclassMayExtendEncodingMimeMapWithoutOverridingEncoder(): void
    {
        $driver=new HttpLifecycleCurlProbe($this->url,[]);
        $driver->set_header('Content-Type','application/x-php-structure');
        self::assertSame("array (\n  'name' => 'Ada',\n)",$driver->encodePayload(['name'=>'Ada']));
    }
    public function testMissingCurlAndSoapExtensionsAreRejectedInActualChildRuntime(): void
    {
        $coverage=FUEL_TEST_TMP.'tmp/http-capability-'.bin2hex(random_bytes(6));
        $active=\PHPUnit\Runner\CodeCoverage::instance()->isActive();
        $command=[PHP_BINARY,'-n','-d','display_errors=stderr'];
        if($active) {
            $modules=glob(ini_get('extension_dir').'/*xdebug*.'.PHP_SHLIB_SUFFIX);
            self::assertNotEmpty($modules,'The active Xdebug module must be locatable for child coverage.');
            $command[]='-d'; $command[]='zend_extension='.$modules[0];
        }
        $command=array_merge($command,[__DIR__.'/fixtures/http_driver_lifecycle_capabilities.php',COREPATH,$coverage,$active?'coverage':'plain']);
        $process=proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        self::assertIsResource($process);
        $output=stream_get_contents($pipes[1]); $errors=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        self::assertSame(0,proc_close($process),$errors); self::assertSame('',$errors);
        self::assertSame(['curl_available'=>false,'soap_available'=>false,
            'curl_exception'=>'RuntimeException','curl_message'=>"Your PHP installation doesn't have cURL enabled. Rebuild PHP with --with-curl",
            'soap_exception'=>'RuntimeException','soap_message'=>"Your PHP installation doesn't have Soap enabled. Rebuild PHP with --enable-soap"],json_decode($output,true,512,JSON_THROW_ON_ERROR));
        if($active) {
            try {
                $raw=unserialize(file_get_contents($coverage),['allowed_classes'=>false]); self::assertIsArray($raw);
                \PHPUnit\Runner\CodeCoverage::instance()->codeCoverage()->append(\SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData::fromLineCoverage($raw),self::class.'::'.__FUNCTION__);
            } finally { unlink($coverage); }
        }
    }    public function testActualHttpResponseHeadersRedirectsAndBackNavigation(): void
    {
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
        self::assertIsResource($socket);
        $address=stream_socket_get_name($socket,false); fclose($socket);
        $directory=FUEL_TEST_TMP.'tmp/response-coverage-'.bin2hex(random_bytes(6)); mkdir($directory,0700);
        $log=FUEL_TEST_TMP.'tmp/response-server.log';
        $active=\PHPUnit\Runner\CodeCoverage::instance()->isActive();
        $environment=getenv();
        $environment['FUEL_HTTP_LIFECYCLE_CORE']=COREPATH;
        $environment['FUEL_HTTP_LIFECYCLE_REPORTS']=$directory;
        $environment['FUEL_HTTP_LIFECYCLE_COVERAGE']=$active?'1':'0';
        $process=proc_open([PHP_BINARY,'-S',$address,__DIR__.'/fixtures/http_response_lifecycle_server.php'],[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,null,$environment);
        self::assertIsResource($process);
        try {
            for($attempt=0;$attempt<100;$attempt++) {
                $probe=@fsockopen('tcp://'.$address,-1,$errno,$error,0.1);
                if(is_resource($probe)) { fclose($probe); break; }
                usleep(20000);
            }
            self::assertLessThan(100,$attempt,file_get_contents($log));
            $base='http://'.$address.'/';
            $request=function(string $case,array $headers=[]) use($base,$directory,$active,$log): array {
                $token=bin2hex(random_bytes(6));
                $headers[]='X-Coverage-Token: '.$token;
                $curl=curl_init($base.'?case='.$case);
                curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>3,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>$headers]);
                $raw=curl_exec($curl);
                self::assertIsString($raw,curl_error($curl).file_get_contents($log));
                $status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE); $length=curl_getinfo($curl,CURLINFO_HEADER_SIZE);
                if($active) {
                    $file=$directory.'/'.$token.'.coverage';
                    self::assertFileExists($file,file_get_contents($log));
                    $coverage=unserialize(file_get_contents($file),['allowed_classes'=>false]);
                    self::assertIsArray($coverage);
                    \PHPUnit\Runner\CodeCoverage::instance()->codeCoverage()->append(\SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData::fromLineCoverage($coverage),self::class.'::'.__FUNCTION__.'#'.$case);
                    unlink($file);
                }
                return [$status,substr($raw,0,$length),substr($raw,$length)];
            };
            [$status,$headers,$body]=$request('headers');
            self::assertSame(201,$status,file_get_contents($log)); self::assertSame('payload',$body);
            self::assertStringContainsString('X-Lifecycle: yes',$headers); self::assertStringContainsString('X-Other: value',$headers);
            self::assertSame(2,substr_count($headers,'Set-Cookie:'));
            self::assertStringContainsString('Set-Cookie: first=1',$headers); self::assertStringContainsString('Set-Cookie: second=2',$headers);
            self::assertSame(1,substr_count($headers,'X-Replace:')); self::assertStringContainsString('X-Replace: new',$headers); self::assertStringNotContainsString('X-Replace: old',$headers);
            self::assertStringContainsString('X-Raw: raw',$headers);
            [$status,$headers,$body]=$request('fcgi'); self::assertStringContainsString('Status: 202 Accepted',$headers); self::assertSame('fcgi',$body);
            [$status,$headers,$body]=$request('sent'); self::assertSame('prefix:false',$body);
            [$status,$headers]=$request('absolute'); self::assertSame(302,$status); self::assertStringContainsString('Location: '.$base.'target',$headers);
            [$status,$headers]=$request('relative'); self::assertSame(303,$status); self::assertStringContainsString('Refresh: 0;url='.$base.'target',$headers);
            [$status,$headers]=$request('empty'); self::assertSame(302,$status); self::assertStringContainsString('Location: '.$base,$headers);
            [$status,$headers]=$request('wildcard'); self::assertStringContainsString('Location: '.$base.'current',$headers);
            [$status,$headers,$body]=$request('unknown'); self::assertSame('no redirect',$body);
            [$status,$headers]=$request('back',['Referer: '.$base.'previous']); self::assertStringContainsString('Location: '.$base.'previous',$headers);
            [$status,$headers]=$request('back',['Referer: https://external.example.test/']); self::assertStringContainsString('Location: '.$base.'fallback',$headers);
            [$status,$headers,$body]=$request('loop'); self::assertSame(409,$status); self::assertStringContainsString('redirect loop',$body);
        } finally {
            proc_terminate($process); foreach($pipes as $pipe) { fclose($pipe); } proc_close($process);
        }
    }}

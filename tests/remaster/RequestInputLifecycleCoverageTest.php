<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\DataProvider;
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RequestInputLifecycleCoverageTest extends TestCase
{
    protected function setUp():void
    {
        require __DIR__.'/fixtures/request_lifecycle_controllers.php';
        \Request::reset_request(true);\Router::$routes=[];$_SERVER['REQUEST_METHOD']='GET';
    }
    public function testControllerExecutionAndInputMutationPreserveRequestContext():void
    {
        \Profiler::init();$events=[];
        foreach(['request_started','controller_started','controller_finished','request_finished','request_created'] as $name)\Event::register($name,static function()use(&$events,$name){$events[]=$name;});
        $request=\Request::forge('request_lifecycle/show/one',false);
        self::assertSame($request,$request->execute(['two']));self::assertSame('show:one',(string)$request);self::assertSame('show:one',$request->response()->body());
        self::assertContains('controller_started',$events);self::assertContains('controller_finished',$events);self::assertContains('request_finished',$events);
        self::assertSame($request,\Request::main());self::assertTrue((bool)\Request::is_hmvc());
        self::assertSame($request,$request->set_method('patch'));self::assertSame('PATCH',$request->get_method());
        foreach(['get','post','json','put','patch','delete'] as $method){$setter='set_'.$method;self::assertSame($request,$request->$setter('one',1));$request->$setter(['two'=>2],null);self::assertSame(1,$request->input()->$method('one'));self::assertSame(2,$request->input()->$method('two'));}
        \Request::active($request);self::assertSame($request->input(),\Input::instance());
        $child=\Request::forge('request_lifecycle/show',false);self::assertSame($request,$child->parent());self::assertSame([$child],$request->children());
        self::assertSame('fallback',$child->param('absent',static fn()=>'fallback'));self::assertSame([],$child->params());
        $child->add_path(FUEL_TEST_TMP);$child->add_path(COREPATH,true);self::assertSame(COREPATH,$child->get_paths()[0]);self::assertContains(FUEL_TEST_TMP,$child->get_paths());
    }
    public function testCallableRoutesAndControllerRouter():void
    {
        \Router::add('named/:name','request_lifecycle/show/:name');$named=\Request::forge('named/ada');self::assertSame('ada',$named->param('name'));self::assertSame(['name'=>'ada'],$named->params());
        \Router::add('callable',static fn($request)=>'callable:'.$request->uri->get());
        self::assertSame('callable:callable',(string)\Request::forge('callable')->execute());
        self::assertSame('chosen:a,b',(string)\Request::forge('request_router/chosen/a/b',false)->execute());
        $_SERVER['REQUEST_METHOD']='POST';\Request::reset_request(true);self::assertSame('posted',(string)\Request::forge('request_lifecycle/show',false)->execute());
    }
    #[DataProvider('invalidRoutes')]
    public function testInvalidControllerActionsReturnNotFound(string $uri):void
    {
        $this->expectException(\HttpNotFoundException::class);\Request::forge($uri,false)->execute();
    }
    public static function invalidRoutes():array{return [['request_abstract/index'],['request_lifecycle/private'],['request_lifecycle/required/one'],['request_lifecycle/missing'],['does_not_exist/index']];}
    public function testControllerMustReturnResponse():void
    {
        $this->expectException(\FuelException::class);$this->expectExceptionMessage('must return a Response');\Request::forge('request_invalid/index',false)->execute();
    }
    public function testInputRejectsInvalidOwnersAndMethods():void
    {
        foreach([static fn()=>\Input::forge('invalid'),static fn()=>\Input::forge(null,'invalid'),static fn()=>new \Input_Instance('invalid'),static fn()=>new \Input_Instance(null,'invalid'),static fn()=>(new \Input_Instance())->_set('unknown',[])] as $callback){try{$callback();self::fail('invalid input accepted');}catch(\FuelException $e){self::assertNotSame('',$e->getMessage());}}
        $_SERVER['HTTP_USER_AGENT']='lifecycle browser';self::assertSame('lifecycle browser',\Input::user_agent());$_SERVER['HTTP_REFERER']='https://example.test';self::assertSame('https://example.test',\Input::referrer());
        $_FILES=['document'=>['name'=>'example.txt']];self::assertSame($_FILES,\Input::file());self::assertSame('example.txt',\Input::file('document.name'));
    }
    #[DataProvider('bodies')]
    public function testHydrationParsesActualContentTypes(string $method,string $contentType,string $body,array $expected,bool $double=false):void
    {
        $_SERVER['REQUEST_METHOD']=$method;$_SERVER['CONTENT_TYPE']=$contentType;\Config::set('security.form-double-urlencoded',$double);
        $input=(new \ReflectionClass(\Input_Instance::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\Input_Instance::class,'raw_input'))->setValue($input,$body);
        (new \ReflectionMethod(\Input_Instance::class,'hydrate'))->invoke($input);
        $getter=strtolower($method);self::assertSame($expected,$input->$getter());self::assertSame($body,$input->raw());
        if(str_starts_with($contentType,'application/xml'))self::assertSame($expected,$input->xml());
    }
    public static function bodies():array{return [
        ['PUT','application/x-www-form-urlencoded','one=1&two=2',['one'=>'1','two'=>'2']],
        ['PATCH','application/x-www-form-urlencoded','one%3Dvalue%26two%3Dtwo',['one'=>'value','two'=>'two'],true],
        ['DELETE','application/xml','<root><one>value</one></root>',['one'=>'value']],
        ['PUT','multipart/form-data; boundary=fixture',"--fixture\r\nContent-Disposition: form-data; name=\"one\"\r\n\r\nvalue\r\n--fixture\r\nContent-Disposition: form-data; name=\"binary\"\r\nContent-Type: application/octet-stream\r\n\r\nbytes\r\n--fixture--\r\n",['one'=>'value','binary'=>"bytes\r\n"]],
    ];}
    #[DataProvider('uris')]
    public function testUriDetectionFallbacks(array $server,bool $cli,array $options,string $expected):void
    {
        class_exists(\Cli::class);$_SERVER=$server;$_GET=[];\Fuel::$is_cli=$cli;\Config::set('base_url','/');\Config::set('index_file',false);
        (new \ReflectionProperty(\Cli::class,'args'))->setValue(null,$options);
        $input=(new \ReflectionClass(\Input_Instance::class))->newInstanceWithoutConstructor();self::assertSame($expected,$input->uri());
    }
    public static function uris():array{return [
        [['ORIG_PATH_INFO'=>'/index.php/original','SCRIPT_NAME'=>'/index.php'],false,[],'/original'],
        [['REQUEST_URI'=>'','SCRIPT_NAME'=>'index.php'],false,[],''],
        [['PATH_INFO'=>'/from/path','SCRIPT_NAME'=>'index.php'],false,[],'/from/path'],
        [[],true,['uri'=>'custom'],'custom'],[[],true,[1=>'/cli/path'],'/cli/path'],[[],true,[],''],
    ];}
    public function testMissingUriCannotBeDetectedOutsideCli():void
    {
        $_SERVER=[];\Fuel::$is_cli=false;$input=(new \ReflectionClass(\Input_Instance::class))->newInstanceWithoutConstructor();$this->expectException(\FuelException::class);$input->uri();
    }
    public function testFormInputTruncationIsReported():void
    {
        $_SERVER['REQUEST_METHOD']='POST';$_SERVER['CONTENT_TYPE']='application/x-www-form-urlencoded';
        $input=(new \ReflectionClass(\Input_Instance::class))->newInstanceWithoutConstructor();(new \ReflectionProperty(\Input_Instance::class,'raw_input'))->setValue($input,str_repeat('a=1&',(int)ini_get('max_input_vars')+2));
        $this->expectException(\PhpErrorException::class);(new \ReflectionMethod(\Input_Instance::class,'hydrate'))->invoke($input);
    }
    public function testExternalDriverForgeAndUnroutedErrorResponse():void
    {
        self::assertInstanceOf(\Request_Curl::class,\Request::forge('http://127.0.0.1:1','curl'));
        self::assertSame(500,\Request::error_response(new \RuntimeException('private'))->status);
        $request=\Request::forge('request_lifecycle/show',false);$request->controller='Unknown_Request_Controller';$this->expectException(\HttpNotFoundException::class);$request->execute();
    }
    public function testIndexQuestionRewriteIsNormalized():void
    {
        $_SERVER['PATH_INFO']='index.php?/fixed';\Config::set('index_file','index.php');\Config::set('base_url','/');$input=(new \ReflectionClass(\Input_Instance::class))->newInstanceWithoutConstructor();self::assertSame('/fixed',$input->uri());
    }
    public function testServerProxyMetadataFallbacks():void
    {
        \Config::set('security.allow_x_headers',true);$_SERVER['HTTP_X_FORWARDED_FOR']='unknown';$_SERVER['HTTP_CLIENT_IP']='invalid';unset($_SERVER['REMOTE_ADDR']);
        self::assertSame('fallback',\Input::real_ip('fallback'));$_SERVER['HTTP_X_FORWARDED_PROTO']='https';self::assertSame('https',\Input::protocol());$_SERVER['QUERY_STRING']='one=1';self::assertSame('one=1',\Input::query_string());
    }
    public function testMissingRequestSearchPathIsRejected():void
    {
        $request=\Request::forge('request_lifecycle/show',false);$this->expectException(\FuelException::class);$request->add_path(FUEL_TEST_TMP.'missing');
    }
}
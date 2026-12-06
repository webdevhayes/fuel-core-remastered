<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
require_once __DIR__.'/fixtures/rest_controller_lifecycle.php';

final class RestControllerLifecycleCoverageTest extends TestCase
{
    private array $state;
    private array $requestState=[];
    protected function setUp(): void
    {
        \Config::load('rest',true);
        $this->state=['rest'=>\Config::get('rest'),'server'=>$_SERVER,'get'=>$_GET,'post'=>$_POST,'env'=>\Fuel::$env,'input'=>(new \ReflectionProperty(\Input::class,'instance'))->getValue()];
        foreach(['main','active'] as $name) { $property=new \ReflectionProperty(\Request::class,$name); $this->requestState[]=[$property,$property->getValue()]; $property->setValue(null,null); }
        $_SERVER=['REQUEST_METHOD'=>'GET','REMOTE_ADDR'=>'127.0.0.1','argc'=>1,'argv'=>['test']]; $_GET=[]; $_POST=[];
        \Config::set('rest',['default_format'=>'json','auth'=>'','valid_logins'=>['ada'=>'secret'],'realm'=>'Lifecycle','ignore_http_accept'=>false,'xml_basenode'=>'response']);
    }
    protected function tearDown(): void
    {
        \Config::set('rest',$this->state['rest']); $_SERVER=$this->state['server']; $_GET=$this->state['get']; $_POST=$this->state['post']; \Fuel::$env=$this->state['env'];
        (new \ReflectionProperty(\Input::class,'instance'))->setValue(null,$this->state['input']);
        foreach($this->requestState as [$property,$value]) { $property->setValue(null,$value); }
    }
    private function request(string $method='GET',array $named=[],array $query=[],?string $extension=null): \Fuel\Core\Request
    {
        $_SERVER['REQUEST_METHOD']=$method;
        $request=\Request::forge('lifecycle',false,$method);
        (new \ReflectionProperty($request,'named_params'))->setValue($request,$named);
        (new \ReflectionProperty($request->input(),'input_get'))->setValue($request->input(),$query);
        (new \ReflectionProperty($request->input(),'detected_ext'))->setValue($request->input(),$extension??'');
        \Request::active($request);
        return $request;
    }
    private function controller(array $configuration=[]): RestLifecycleController
    {
        $controller=new RestLifecycleController($this->request());
        $controller->configure($configuration);
        $controller->before();
        return $controller;
    }
    public function testRestRouterDispatchesMethodsArgumentsAndFallbackActions(): void
    {
        $controller=$this->controller();
        $response=$controller->after($controller->router('item',['42']));
        self::assertSame(['id'=>'42','method'=>'GET'],json_decode($response->body(),true,512,JSON_THROW_ON_ERROR));
        self::assertSame('application/json',$response->get_header('Content-Type'));
        $request=$this->request('POST');
        $controller=new RestLifecycleController($request); $controller->before();
        self::assertSame(['id'=>'7','method'=>'POST'],$controller->router('item',['7']));
        self::assertSame('fallback',$controller->router('fallback',[]));
        self::assertNull($controller->router('missing',[]));
        self::assertSame(405,$controller->after(null)->status);
        $explicit=\Response::forge('explicit',202);
        self::assertSame($explicit,$controller->after($explicit));
    }
    #[DataProvider('formats')]
    public function testResponseFormattingStatusesAndUnsupportedOutputs(string $format,$data,int $status,string $needle): void
    {
        $controller=$this->controller(['format'=>$format]);
        $response=$controller->renderData($data,$status);
        self::assertSame($status,$response->status);
        self::assertStringContainsString($needle,(string)$response->body());
    }
    public static function formats(): array
    {
        return [['json',['name'=>'Ada'],201,'{"name":"Ada"}'],['xml',['name'=>'Ada'],200,'<response>'],['unknown','plain body',200,'plain body'],['unknown',['name'=>'Ada'],200,'returned an array or object']];
    }
    public function testEmptyResponseDefaultStatusAndProductionUnsupportedFormats(): void
    {
        $controller=$this->controller(['format'=>'json']);
        self::assertSame(204,$controller->renderData([])->status);
        $controller->status(202);
        self::assertSame(202,$controller->renderData(['accepted'=>true])->status);
        \Fuel::$env=\Fuel::PRODUCTION;
        $controller->configure(['format'=>'unknown']);
        self::assertSame(406,$controller->renderData(['name'=>'Ada'],200)->status);
        self::assertSame(422,$controller->renderData(new \stdClass,422)->status);
    }
    #[DataProvider('negotiation')]
    public function testFormatNegotiationHonorsExplicitAndWeightedFormats(array $named,array $query,?string $accept,?string $fallback,string $expected): void
    {
        $request=$this->request('GET',$named,$query);
        if($accept!==null) { $_SERVER['HTTP_ACCEPT']=$accept; }
        $controller=new RestLifecycleController($request);
        $controller->configure(['rest_format'=>$fallback]);
        self::assertSame($expected,$controller->detectFormat());
    }
    public static function negotiation(): array
    {
        return [[['format'=>'xml'],[],null,null,'xml'],[[],['format'=>'json'],null,null,'json'],[[],[],'*/*','json','json'],[[],[],'application/xml;q=0.1,application/json;q=0.9',null,'json'],[[],[],'application/xml;q=0.1, application/json;q=0.9',null,'json'],[[],[],'application/*',null,'xml'],[[],[],'image/png','json','json'],[[],[],null,null,'json']];
    }
    public function testRouterUsesRecognizedExtensionsAndFallsBackForUnknownExtension(): void
    {
        foreach(['xml','unsupported'] as $extension) {
            $controller=new RestLifecycleController($this->request('GET',[],[],$extension)); $controller->before();
            $response=$controller->after($controller->router('item',[]));
            self::assertSame($extension==='xml'?'application/xml':'application/json',$response->get_header('Content-Type'));
        }
    }
    public function testLanguageAndNamedParameterHelpers(): void
    {
        $controller=new RestLifecycleController($this->request('GET',['id'=>'42']));
        self::assertSame('42',$controller->param('id'));
        self::assertSame(['id'=>'42'],$controller->params());
        self::assertNull($controller->detectLanguage());
        $_SERVER['HTTP_ACCEPT_LANGUAGE']='en-GB'; self::assertSame('en-GB',$controller->detectLanguage());
        $_SERVER['HTTP_ACCEPT_LANGUAGE']='en-GB;q=0.9, fr;q=0.5'; self::assertSame(['en-GB','fr'],$controller->detectLanguage());
    }
    public function testBasicCredentialsAndAuthorizationChallenge(): void
    {
        $controller=$this->controller(['auth'=>'basic']);
        self::assertFalse($controller->credentials(''));
        self::assertFalse($controller->credentials('missing'));
        self::assertFalse($controller->credentials('ada','wrong'));
        self::assertTrue($controller->credentials('ada'));
        $_SERVER['PHP_AUTH_USER']='ada'; $_SERVER['PHP_AUTH_PW']='secret';
        self::assertTrue($controller->basicAuth());
        unset($_SERVER['PHP_AUTH_USER'],$_SERVER['PHP_AUTH_PW']);
        $_SERVER['HTTP_AUTHORIZATION']='Basic '.base64_encode('ada:secret');
        self::assertTrue($controller->basicAuth());
        $_SERVER['HTTP_AUTHORIZATION']='Basic '.base64_encode('ada:wrong');
        self::assertFalse($controller->basicAuth());
        $response=$controller->after($controller->router('item',[]));
        self::assertSame(401,$response->status);
        self::assertSame('Basic realm="Lifecycle"',$response->get_header('WWW-Authenticate'));
        self::assertSame('Not Authorized',json_decode($response->body(),true,512,JSON_THROW_ON_ERROR)['error']);
    }
    public function testCustomAuthorizationMayReturnBooleanOrAResponse(): void
    {
        $controller=$this->controller(['auth'=>'authorize']);
        self::assertSame(['id'=>'default','method'=>'GET'],$controller->router('item',[]));
        $controller->authorization=\Response::forge('custom denied',403);
        self::assertSame($controller->authorization,$controller->router('item',[]));
        $controller->configure(['auth'=>'missing_authentication']);
        self::assertSame(401,$controller->after($controller->router('item',[]))->status);
    }
    private function digest(): string
    {
        return 'username="Mufasa",realm="testrealm@host.com",nonce="dcd98b7102dd2f0e8b11d0f600bfb0c093",uri="/dir/index.html",qop=auth,nc=00000001,cnonce="0a4f113b",response="6629fae49393a05397450978507c4ef1"';
    }
    public function testDigestAuthenticationAcceptsKnownProtocolResponse(): void
    {
        \Config::set('rest.valid_logins',['Mufasa'=>'Circle Of Life']); \Config::set('rest.realm','testrealm@host.com');
        $controller=$this->controller(['auth'=>'digest']);
        $_SERVER['PHP_AUTH_DIGEST']=$this->digest();
        self::assertTrue($controller->digestAuth());
        self::assertSame(['id'=>'default','method'=>'GET'],$controller->router('item',[]));
        $_SERVER['PHP_AUTH_DIGEST']=str_replace('6629fae49393a05397450978507c4ef1','invalid',$this->digest());
        self::assertFalse($controller->digestAuth());
    }
    public function testDigestAuthorizationHeaderAndMalformedChallenges(): void
    {
        \Config::set('rest.valid_logins',['Mufasa'=>'Circle Of Life']); \Config::set('rest.realm','testrealm@host.com');
        $controller=$this->controller(['auth'=>'digest']);
        $_SERVER['HTTP_AUTHORIZATION']='Digest '.$this->digest();
        self::assertTrue($controller->digestAuth());
        $_SERVER['HTTP_AUTHORIZATION']='malformed';
        self::assertFalse($controller->digestAuth());
        unset($_SERVER['HTTP_AUTHORIZATION']);
        self::assertFalse($controller->digestAuth());
        self::assertStringContainsString('Digest realm=', $controller->after(null)->get_header('WWW-Authenticate'));
    }
    public function testTemplateAndHybridControllersUseActualViewsAndRestResponses(): void
    {
        $file=FUEL_TEST_TMP.'tmp/controller-template.php'; file_put_contents($file,'<h1>Template</h1>');
        $request=$this->request();
        $template=new TemplateLifecycleController($request); $template->template=$file; $template->before();
        self::assertSame('<h1>Template</h1>',(string)$template->after(null)->body());
        self::assertSame('explicit',$template->after('explicit')->body());
        $hybrid=new HybridLifecycleController($request); $hybrid->template=$file; $hybrid->before();
        self::assertSame('page',$hybrid->router('page',[]));
        self::assertSame(['name'=>'Ada'],$hybrid->router('item',[]));
        self::assertSame('<h1>Template</h1>',(string)$hybrid->after(null)->body());
        $hybrid->setResponseBody('stored'); self::assertSame('stored',$hybrid->after(null)->body());
        self::assertSame(['name'=>'Ada'],json_decode($hybrid->after(['name'=>'Ada'])->body(),true,512,JSON_THROW_ON_ERROR));
        $_SERVER['HTTP_X_REQUESTED_WITH']='XMLHttpRequest';
        $rest=new HybridLifecycleController($this->request()); $rest->before();
        self::assertTrue($rest->is_restful());
        self::assertSame(['name'=>'Ada'],json_decode($rest->after($rest->router('item',[]))->body(),true,512,JSON_THROW_ON_ERROR));
    }
    public function testHybridUnknownActionReportsNotFound(): void
    {
        $hybrid=new HybridLifecycleController($this->request()); $hybrid->template=null; $hybrid->before();
        $this->expectException(\HttpNotFoundException::class);
        $hybrid->router('missing',[]);
    }
    public function testMalformedDigestIsRejectedWithoutRuntimeWarnings(): void
    {
        $controller=$this->controller(['auth'=>'digest']);
        foreach(['malformed','Digest username="ada"'] as $authorization) {
            $_SERVER['HTTP_AUTHORIZATION']=$authorization;
            self::assertFalse($controller->digestAuth());
            self::assertStringContainsString('Digest realm=', $controller->after(null)->get_header('WWW-Authenticate'));
        }
    }}

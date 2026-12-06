<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\DataProvider;
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SecurityLifecycleCoverageTest extends TestCase
{
    public function testRecursiveSanitizingAndObjectContracts():void
    {
        $value=new SecurityLifecycleValue();self::assertSame($value,\Security::clean($value));self::assertTrue($value->sanitized());$value->unsanitize();self::assertSame($value,\Security::htmlentities($value));self::assertTrue($value->sanitized());
        $array=new \ArrayObject(['value'=>'<b>unsafe</b>']);self::assertSame($array,\Security::clean($array,['strip_tags']));self::assertSame('unsafe',$array['value']);
        self::assertSame(['one','two'],\Security::strip_tags(['<b>one</b>','<i>two</i>']));
        self::assertSame('abc',\Security::clean('a1b2c','0-9'));self::assertSame('ABC',\Security::clean('abc','strtoupper'));
        self::assertSame(['&lt;x&gt;'],\Security::htmlentities(['<x>']));
        $object=(object)['value'=>'<x>'];$object->self=$object;self::assertSame($object,\Security::htmlentities($object));self::assertSame('&lt;x&gt;',$object->value);self::assertSame($object,$object->self);
        $array=new \ArrayIterator(['value'=>'<x>']);self::assertSame($array,\Security::htmlentities($array));self::assertSame('&lt;x&gt;',$array['value']);
        $stringable=new class {function __toString(){return '<x>';}};self::assertSame('&lt;x&gt;',\Security::htmlentities($stringable));
        $allowed=new \DateTimeImmutable('2020-01-01');\Config::set('security.whitelisted_classes',[\DateTimeInterface::class]);self::assertSame($allowed,\Security::htmlentities($allowed));
        self::assertSame(['alert(1)safe',2],\Security::xss_clean(['<script>alert(1)</script>safe',2]));
        \Config::set('security.whitelisted_classes',[]);$this->expectException(\RuntimeException::class);\Security::htmlentities(new \DateTimeImmutable());
    }
    public function testConfigurationRequiresOutputFilter():void
    {
        class_exists(\Security::class);\Config::set('security.output_filter',null);$this->expectException(\FuelException::class);\Security::_init();
    }
    public function testLegacyTokenReuseAndRotation():void
    {
        class_exists(\Security::class);\Config::set('security.csrf_rotate',false);$_COOKIE['fuel_csrf_token']='existing-token';\Security::_init();
        \Security::set_token(false);self::assertSame('existing-token',\Security::fetch_token());self::assertTrue(\Security::check_token('existing-token'));self::assertFalse(\Security::check_token('wrong'));
        \Security::set_token(true);self::assertNotSame('existing-token',\Security::fetch_token());self::assertSame(128,strlen(\Security::fetch_token()));
    }
    #[DataProvider('invalidSessions')]
    public function testSessionModeRejectsMissingOrMalformedSessionNames($name):void
    {
        class_exists(\Security::class);\Config::set('security.csrf_session',$name);$this->expectException(\SecurityException::class);(new \ReflectionMethod(\Security::class,'csrf_session'))->invoke(null);
    }
    public static function invalidSessions():array{return [[false],[''],['missing-session']];}
    public function testSessionTokenCanBeReusedWithRealEncryptedFileSession():void
    {
        class_exists(\Security::class);$config=require COREPATH.'config/session.php';$config['driver']='file';$config['file']=['cookie_name'=>'security_lifecycle','path'=>FUEL_TEST_TMP.'tmp','gc_probability'=>0];$config['match_ua']=false;$config['rotation_time']=false;
        $session=\Session::forge($config);$session->start();
        try {\Config::set('security.csrf_mode','session');\Config::set('security.csrf_session','security_lifecycle');\Config::set('security.csrf_keys',['current'=>str_repeat('s',32)]);\Config::set('security.csrf_key_id','current');\Security::_init();$token=\Security::fetch_token();\Security::set_token(false);self::assertSame($token,\Security::fetch_token());self::assertTrue(\Security::check_token($token));}
        finally{$session->close(false);}
    }
    public function testRequestRejectsNonArrayExemptionPolicy():void
    {
        $_SERVER['REQUEST_METHOD']='POST';\Config::set('security.csrf_exemptions','all');$this->expectException(\SecurityException::class);\Security::check_request();
    }
    public function testSessionTokenInputReadsActualBodyAfterHeaderValidation():void
    {
        class_exists(\Security::class);\Config::set('security.csrf_token_header','X-CSRF-Token');$_SERVER['REQUEST_METHOD']='PUT';
        $input=(new \ReflectionClass(\Input_Instance::class))->newInstanceWithoutConstructor();$input->_set('put',['fuel_csrf_token'=>'body-token']);(new \ReflectionProperty(\Input::class,'instance'))->setValue(null,$input);
        self::assertSame('body-token',(new \ReflectionMethod(\Security::class,'session_token_input'))->invoke(null));
        \Config::set('security.csrf_token_header',[]);$this->expectException(\SecurityException::class);(new \ReflectionMethod(\Security::class,'session_token_input'))->invoke(null);
    }
}
final class SecurityLifecycleValue implements \Sanitization
{
    private bool $clean=false;
    public function sanitize(){$this->clean=true;return $this;}
    public function unsanitize(){$this->clean=false;return $this;}
    public function sanitized(){return $this->clean;}
}
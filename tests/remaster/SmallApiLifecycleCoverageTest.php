<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\DataProvider;
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SmallApiLifecycleCoverageTest extends TestCase
{
    public function testHtmlAudioSourcesAndNestedListsPreserveAttributes():void
    {
        \Html::$html5=true;
        self::assertSame('<audio controls="controls"><source src="one.mp3" /><source src="two.ogg" /></audio>',\Html::audio(['one.mp3','two.ogg'],['controls'=>'controls']));
        self::assertSame('<audio><source src="one.mp3" /></audio>',\Html::audio('one.mp3'));
        $list=\Html::ul(['Top'=>['Child']]);self::assertStringContainsString('Top',$list);self::assertStringContainsString('<li>Child</li>',$list);self::assertSame(2,substr_count($list,'<ul>'));
        \Html::$html5=false;self::assertNull(\Html::audio('one.mp3'));
        $this->expectException(\TypeError::class);(new \ReflectionMethod(\Html::class,'build_list'))->invoke(null,'ul','invalid');
    }
    public function testModernStringAndDateContracts():void
    {
        self::assertTrue(\Str::starts_with('Alpha','AL',true));self::assertFalse(\Str::starts_with('Alpha','AL'));self::assertTrue(\Str::ends_with('Alpha','PHA',true));self::assertFalse(\Str::ends_with('Alpha','PHA'));
        self::assertMatchesRegularExpression('/^[a-zA-Z0-9]{32}$/',\Str::random('alnum',32));self::assertIsInt(\Str::random('basic'));self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',\Str::random('uuid'));
        $date=\Date::create_from_string('2024-02-29 12:34:56','%Y-%m-%d %H:%M:%S');self::assertSame('2024-02-29 12:34:56',$date->format('%Y-%m-%d %H:%M:%S'));self::assertSame(124,\Date::strptime('2024-02-29','%Y-%m-%d')['tm_year']);
    }
    public function testStringLastCharacterAndSubstringCountsPreserveByteAndMultibyteSemantics():void
    {
        self::assertSame('éz',\Str::strrchr('aébéz','é',false,'UTF-8'));self::assertSame('aéb',\Str::strrchr('aébéz','é',true,'UTF-8'));self::assertSame(2,\Str::substr_count('aébéz','é',1,'UTF-8'));
        $encoding=\Fuel::$encoding;try{\Fuel::$encoding=false;self::assertSame(':c',\Str::strrchr('a:b:c',':'));self::assertSame('a:b',\Str::strrchr('a:b:c',':',true));self::assertSame(1,\Str::substr_count('a:b:c',':',2));}finally{\Fuel::$encoding=$encoding;}
    }
    public function testProblemStatusUsesExceptionTypesInsteadOfArbitraryCodes():void
    {
        self::assertSame(400,\Http_Problem::status(new \HttpBadRequestException()));self::assertSame(403,\Http_Problem::status(new \HttpNoAccessException()));self::assertSame(404,\Http_Problem::status(new \HttpNotFoundException()));self::assertSame(500,\Http_Problem::status(new \RuntimeException('private',404)));
    }
    public function testDateRetainsMktimeFailureException():void
    {
        require __DIR__.'/fixtures/small_api_mktime_boundary.php';$this->expectException(\OutOfBoundsException::class);$this->expectExceptionMessage('Input was invalid');\Date::create_from_string('2024-02-29','%Y-%m-%d');
    }
    public function testFormAttributeWrapperDropsLabelMetadata():void
    {
        self::assertSame('name="field" class="entry"',(new \ReflectionMethod(\Form::class,'attr_to_string'))->invoke(null,['label'=>'Private label','name'=>'field','class'=>'entry']));
    }
    public function testFormAttributeWrapperPreservesProtectedApplicationOverride():void
    {
        $instance=new class('small_override') extends \Form_Instance {protected function attr_to_string($attr){return 'override:'.$attr['name'];}};
        (new \ReflectionProperty(\Form::class,'instance'))->setValue(null,$instance);self::assertSame('override:field',(new \ReflectionMethod(\Form::class,'attr_to_string'))->invoke(null,['name'=>'field']));
    }
    #[DataProvider('invalidProblems')]
    public function testProblemMemberValidationRejectsMalformedWireShape($status,array $members,string $message):void
    {
        $this->expectException(\InvalidArgumentException::class);$this->expectExceptionMessage($message);\Http_Problem::response($status,$members);
    }
    public static function invalidProblems():array{return [[200,[],'supported HTTP error'],[400,[0=>'value'],'string names'],[400,['title'=>42],'must be a string'],[400,['instance'=>'invalid path'],'URI references']];}
    public function testPaginationKeepsCurrentPageWhenRoundingWindowEndsEarly():void
    {
        $pagination=new \Pagination(['total_items'=>100,'per_page'=>10,'current_page'=>5,'num_links'=>1,'link_offset'=>0.99,'pagination_url'=>'http://example.test/{page}','uri_segment'=>'page']);
        $raw=$pagination->pages_render(true);self::assertStringContainsString('5',$raw);
    }
    public function testCookieHeadersUseActualNativeHttpRuntime():void
    {
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);self::assertIsResource($socket);$address=stream_socket_get_name($socket,false);fclose($socket);$report=FUEL_TEST_TMP.'tmp/small-cookie-'.bin2hex(random_bytes(6));$active=\PHPUnit\Runner\CodeCoverage::instance()->isActive();$environment=getenv();$environment['SMALL_API_CORE']=COREPATH;$environment['SMALL_API_REPORT']=$report;$environment['SMALL_API_COVERAGE']=$active?'coverage':'plain';
        $process=proc_open([PHP_BINARY,'-d','pcov.enabled=0','-S',$address,__DIR__.'/fixtures/small_api_http.php'],[1=>['file',$report.'.log','a'],2=>['file',$report.'.log','a']],$pipes,null,$environment);self::assertIsResource($process);
        try {
            $ready=false;for($attempt=0;$attempt<100;$attempt++){if($probe=@stream_socket_client('tcp://'.$address,$errno,$error,0.05)){fclose($probe);$ready=true;break;}usleep(10000);}self::assertTrue($ready);
            $body=file_get_contents('http://'.$address.'/');self::assertSame(['plain'=>true,'modern'=>true,'delete'=>true,'removed'=>true],json_decode($body,true,512,JSON_THROW_ON_ERROR));
            $headers=implode("\n",http_get_last_response_headers());self::assertStringContainsString('small_plain=plain;',$headers);self::assertStringContainsString('small_modern=modern;',$headers);self::assertStringContainsString('path=/scope; secure; HttpOnly; SameSite=Strict',$headers);self::assertStringContainsString('small_delete=deleted;',$headers);self::assertStringContainsString('SameSite=Lax',$headers);
            if($active){$raw=unserialize(file_get_contents($report),['allowed_classes'=>false]);\PHPUnit\Runner\CodeCoverage::instance()->codeCoverage()->append(\SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData::fromLineCoverage($raw),self::class.'::native-cookie');}
        }finally{proc_terminate($process);proc_close($process);foreach(glob($report.'*') as $file)unlink($file);}
    }
    #[DataProvider('capabilityModes')]
    public function testMinimalRuntimeCapabilityGuards(string $mode,string $expected):void
    {
        $active=\PHPUnit\Runner\CodeCoverage::instance()->isActive();$report=FUEL_TEST_TMP.'tmp/small-api-'.bin2hex(random_bytes(6));$command=[PHP_BINARY,'-n'];
        if($active){$modules=glob(ini_get('extension_dir').'/*xdebug*.'.PHP_SHLIB_SUFFIX);self::assertNotEmpty($modules);$command[]='-d';$command[]='zend_extension='.$modules[0];}
        $command=array_merge($command,[__DIR__.'/fixtures/small_api_capabilities.php',COREPATH,$report,$mode,$active?'coverage':'plain']);$process=proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes);self::assertIsResource($process);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);self::assertSame(0,proc_close($process),$err);self::assertSame('',$err);self::assertStringContainsString($expected,$out);
        if($active){$raw=unserialize(file_get_contents($report),['allowed_classes'=>false]);\PHPUnit\Runner\CodeCoverage::instance()->codeCoverage()->append(\SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData::fromLineCoverage($raw),self::class.'::'.$mode);unlink($report);}
    }
    public static function capabilityModes():array{return [['missing-libxml','libxml is required'],['missing-composer','Composer is not installed'],['composer-discovery','external composer provider'],['legacy-testcase',\RuntimeException::class]];}
}
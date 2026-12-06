<?php
namespace Fuel\Core\Tests\Remaster;
use Fuel\Core\Lang;
use PHPUnit\Framework\TestCase;
final class LanguageLifecycleCoverageTest extends TestCase
{
    private array $state;
    private array $config;
    private $finder;
    private string $root;
    protected function setUp(): void
    {
        $this->state = [Lang::$lines,Lang::$loaded_files,Lang::$fallback];
        $this->config = ['language'=>\Config::get('language'),'language_fallback'=>\Config::get('language_fallback'),'lang'=>\Config::get('lang')];
        $this->root = FUEL_TEST_TMP.'language-'.bin2hex(random_bytes(4)).DS;
        mkdir($this->root.'lang/en',0700,true);
        mkdir($this->root.'lang/fr',0700,true);
        $property = new \ReflectionProperty(\Finder::class,'instance');
        $this->finder = $property->getValue();
        $property->setValue(null,\Finder::forge([$this->root,APPPATH,COREPATH]));
        Lang::$lines = Lang::$loaded_files = [];
        \Config::set('language','fr');
        \Config::set('language_fallback',['en','fr']);
        Lang::_init();
    }
    protected function tearDown(): void
    {
        [Lang::$lines,Lang::$loaded_files,Lang::$fallback] = $this->state;
        foreach ($this->config as $key=>$value) \Config::set($key,$value);
        (new \ReflectionProperty(\Finder::class,'instance'))->setValue(null,$this->finder);
    }
    public function testFallbackMergingCachingReloadingAndLanguageSwitch(): void
    {
        file_put_contents($this->root.'lang/en/lifecycle.php',"<?php return ['hello'=>'Hello :name','nested'=>['fallback'=>'yes','value'=>'English']];");
        file_put_contents($this->root.'lang/fr/lifecycle.php',"<?php return ['hello'=>'Bonjour :name','nested'=>['value'=>'French']];");
        self::assertSame(['hello'=>'Bonjour :name','nested'=>['fallback'=>'yes','value'=>'French']],Lang::load('lifecycle',true));
        self::assertSame('Bonjour Ada',Lang::get('lifecycle.hello',['name'=>'Ada']));
        self::assertSame('yes',Lang::get('lifecycle.nested.fallback'));
        self::assertSame('Bonjour :name',Lang::load('lifecycle',true)['hello']);
        self::assertFalse(Lang::load('lifecycle'));
        self::assertFalse(Lang::load('lifecycle',false));
        self::assertFalse(Lang::load('lifecycle','absent'));
        self::assertTrue(Lang::set_lang('en',true));
        self::assertSame('Hello Ada',Lang::get('lifecycle.hello',['name'=>'Ada']));
        self::assertFalse(Lang::set_lang('en',true));
        self::assertFalse(Lang::set_lang(''));
        self::assertSame('Bonjour :name',Lang::load('lifecycle.php','explicit','fr',true,true)['hello']);
        self::assertSame([],Lang::load('coverage-missing-language',true));
        \Config::set('language',null);
        self::assertSame('en',Lang::get_lang());
    }
    public function testArrayMergeOverwriteSetDeleteAndMissingLanguageDefaults(): void
    {
        Lang::load(['nested'=>['first'=>'one','second'=>'two']],null,'fr');
        Lang::load(['nested'=>['first'=>'new']],null,'fr');
        self::assertSame(['first'=>'new','second'=>'two'],Lang::get('nested'));
        Lang::load(['nested'=>['third'=>'three']],null,'fr',true);
        self::assertSame(['third'=>'three'],Lang::get('nested'));
        Lang::load(['nested'=>['first'=>'one','second'=>'two']],'group','fr');
        Lang::load(['nested'=>['third'=>'three']],'group','fr',true);
        self::assertSame(['third'=>'three'],Lang::get('group.nested'));
        Lang::set('greeting',static fn()=>'Hello :name','group','de');
        self::assertSame('Hello Sam',Lang::get('group.greeting',['name'=>'Sam'],null,'de'));
        self::assertTrue(Lang::delete('greeting','group','de'));
        self::assertFalse(Lang::delete('missing',null,'zz'));
        self::assertSame('fallback',Lang::get('missing',[],'fallback','zz'));
        self::assertFalse(Lang::save('missing-group','missing','fr'));
    }
    public function testPhpJsonAndYamlFilesPersistPathsAndNestedValues(): void
    {
        $contents = ['hello'=>'Hello :name','nested'=>['path'=>APPPATH.'images/logo.png','number'=>4]];
        foreach (['php','json','yml'] as $type) {
            $path = $this->root.'saved/nested/messages.'.$type;
            self::assertTrue(Lang::save($path,$contents,'en'));
            self::assertSame($contents,Lang::load($path,'saved-'.$type,'en',false,true));
            self::assertTrue(Lang::save($path,$contents,'en'));
        }
        Lang::load(['entry'=>'persisted'],'persist-group','en');
        self::assertTrue(Lang::save($this->root.'persist-group','persist-group','en'));
        self::assertSame(['entry'=>'persisted'],require $this->root.'persist-group.php');
        $driver = new \Lang_Php($this->root.'saved/nested/messages.php',['en']);
        self::assertTrue($driver->save($this->root.'saved/nested/messages.php',$contents));
        self::assertSame($contents,$driver->load(true));
        self::assertFalse((new \Lang_Json())->save('MissingCoverageLangNamespace::messages.json',$contents));
    }
    public function testIniFileSubstitutesPathVariables(): void
    {
        $path = $this->root.'lang/en/messages.ini';
        file_put_contents($path,"hello = \"Hello :name\"\n[assets]\npath = \"%APPPATH%images/logo.png\"\n");
        self::assertSame(['hello'=>'Hello :name','assets'=>['path'=>APPPATH.'images/logo.png']],Lang::load($path,'ini','en'));
        $this->expectException(\LangException::class);
        Lang::save($this->root.'unsupported.ini',['hello'=>'value']);
    }
    public function testUnknownLoaderTypeIsRejected(): void
    {
        $this->expectException(\FuelException::class);
        Lang::load('messages.coverageunknown');
    }
    public function testUnknownSaveTypeIsRejected(): void
    {
        $this->expectException(\LangException::class);
        Lang::save('messages.coverageunknown',['key'=>'value']);
    }
    public function testDatabaseLanguageInsertUpdateFallbackAndEmptyRows(): void
    {
        $name = 'coverage-language-'.bin2hex(random_bytes(4));
        $db = \Database_Connection::instance($name,['type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:'],'charset'=>'UTF-8']);
        \Config::set('lang.database',$name);
        \Config::set('lang.table_name','coverage_language');
        try {
            $db->query(\DB::UPDATE,'CREATE TABLE coverage_language (identifier TEXT, language TEXT, lang TEXT, hash TEXT)',false);
            $driver = new \Lang_Db('greetings',['fr','en']);
            self::assertTrue($driver->save('en/greetings.db',['nested'=>['fallback'=>'yes','value'=>'English']]));
            self::assertTrue($driver->save('fr/greetings.db',['nested'=>['value'=>'French']]));
            self::assertSame('greetings',$driver->group());
            self::assertSame(['nested'=>['fallback'=>'yes','value'=>'French']],$driver->load());
            self::assertSame(['nested'=>['value'=>'French']],$driver->load(true));
            self::assertTrue($driver->save('fr/greetings.db',['updated'=>'Oui']));
            self::assertSame(['nested'=>['fallback'=>'yes','value'=>'English'],'updated'=>'Oui'],$driver->load());
            self::assertSame([], (new \Lang_Db('missing',['en']))->load());
            $db->query(\DB::UPDATE,"INSERT INTO coverage_language VALUES ('empty','en','','empty')",false);
            self::assertSame([], (new \Lang_Db('empty',['en']))->load());
            self::assertTrue($driver->save('en/paths.db',['path'=>APPPATH.'image.png','nested'=>['path'=>COREPATH.'config','number'=>7]]));
            $row = $db->query(\DB::SELECT,"SELECT lang FROM coverage_language WHERE identifier='paths'",false)->current();
            self::assertSame(['path'=>'%APPPATH%image.png','nested'=>['path'=>'%COREPATH%config','number'=>7]],unserialize($row['lang']));
            \Config::set('lang.table_name','missing_language_table');
            $this->expectException(\Database_Exception::class);
            (new \Lang_Db('greetings',['en']))->load();
        } finally { $db->disconnect(); unset(\Database_Connection::$instances[$name]); }
    }
    public function testNamespacedLanguageSaveUsesModuleRoot(): void
    {
        $property = new \ReflectionProperty(\Autoloader::class,'namespaces');
        $namespaces = $property->getValue();
        mkdir($this->root.'module/classes',0700,true);
        \Autoloader::add_namespace('\CoverageLanguageModule',$this->root.'module/classes/');
        try {
            self::assertTrue(Lang::save('CoverageLanguageModule::messages.json',['hello'=>'module'],'en'));
            self::assertSame(['hello'=>'module'],json_decode(file_get_contents($this->root.'module/lang/en/messages.json'),true));
            self::assertFalse((new CoverageEmptyLanguageFormatter())->save($this->root.'empty.lang',['key'=>'value']));
            self::assertFileDoesNotExist($this->root.'empty.lang');
        } finally { $property->setValue(null,$namespaces); }
    }}

final class CoverageEmptyLanguageFormatter extends \Lang_File
{
    protected function load_file($file) { return []; }
    protected function export_format($contents) { return ''; }
}

<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
final class AssetLifecycleCoverageTest extends TestCase
{
    private array $state;
    private string $root;
    private string $public;
    protected function setUp(): void {
        class_exists('Asset');
        $this->state=[\Config::$items,\Config::$loaded_files,(new \ReflectionProperty(\Config::class,'itemcache'))->getValue(),(new \ReflectionProperty(\Asset::class,'_instances'))->getValue(),(new \ReflectionProperty(\Asset::class,'_instance'))->getValue()];
        $this->root=FUEL_TEST_TMP.'asset-'.bin2hex(random_bytes(5)).DS;
        $this->public=DOCROOT.'asset-coverage-'.bin2hex(random_bytes(5)).DS;
        foreach(['css','js','img','css/nested'] as $folder)mkdir($this->root.$folder,0700,true);
        mkdir($this->public.'css',0700,true);
        file_put_contents($this->root.'css/site.css','body{color:red}');file_put_contents($this->root.'js/site.js','window.fixture=true;');file_put_contents($this->root.'img/logo.svg','<svg/>');file_put_contents($this->root.'css/nested/extra.css','nested{}');
        file_put_contents($this->public.'css/public.css','public{}');touch($this->public.'css/public.css',1700000000);
        (new \ReflectionProperty(\Asset::class,'_instances'))->setValue(null,[]);(new \ReflectionProperty(\Asset::class,'_instance'))->setValue(null,null);
    }
    protected function tearDown(): void {
        [\Config::$items,\Config::$loaded_files]=$this->state;(new \ReflectionProperty(\Config::class,'itemcache'))->setValue(null,$this->state[2]);(new \ReflectionProperty(\Asset::class,'_instances'))->setValue(null,$this->state[3]);(new \ReflectionProperty(\Asset::class,'_instance'))->setValue(null,$this->state[4]);
        $files=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->public,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);foreach($files as $file)$file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());rmdir($this->public);
    }
    private function asset(array $config=[]): \Fuel\Core\Asset_Instance {
        return \Asset::forge('coverage-'.bin2hex(random_bytes(4)),$config+['paths'=>[$this->root],'url'=>'/','add_mtime'=>false,'indent_level'=>0]);
    }
    public function testFacadeCachesInstancesAndForwardsTypedAndCustomAssets(): void {
        self::assertFalse(\Asset::instance('missing'));
        $default=\Asset::forge('default',['paths'=>[$this->root],'url'=>'/','add_mtime'=>false,'indent_level'=>0]);
        self::assertSame($default,\Asset::instance());self::assertSame($default,\Asset::forge('default',['url'=>'ignored']));
        self::assertStringContainsString('rel="stylesheet"',\Asset::css('site.css'));self::assertStringContainsString('window.fixture=true;',\Asset::js('site.js',[],null,true));self::assertStringContainsString('alt="Logo"',\Asset::img('logo.svg',['alt'=>'Logo']));
        \Asset::add_type('text',$this->root,static fn($file,$attr,$inline)=>'custom:'.$file);
        self::assertSame('custom:literal',\Asset::text('literal',[],null,true));
        self::assertSame($this->root.'css/site.css',\Asset::find_file('site.css','css'));
        self::assertSame('/'.$this->root.'css/site.css',\Asset::get_file('site.css','css'));
        \Asset::add_path($this->public);self::assertSame($this->public.'css/public.css',\Asset::find_file('public.css','css'));\Asset::remove_path($this->public);self::assertFalse(\Asset::find_file('public.css','css'));
        \Asset::css('site.css',[],'facade');self::assertStringContainsString('site.css',\Asset::render('facade'));
    }
    public function testImplicitDefaultInstanceIsCreatedOnFirstUse(): void {
        self::assertInstanceOf(\Fuel\Core\Asset_Instance::class,\Asset::instance());self::assertSame(\Asset::instance(),\Asset::instance('default'));
    }
    public function testPathPrecedenceRemovalAndFolderLookup(): void {
        $asset=$this->asset(['folders'=>['css'=>$this->public.'css']]);
        self::assertSame($this->public.'css/public.css',$asset->find_file('public.css','css'));
        self::assertSame($asset,$asset->add_path($this->root,['css']));self::assertSame($this->root.'css/nested/extra.css',$asset->find_file('extra.css','css','nested'));
        self::assertSame($asset,$asset->remove_path($this->root,['css']));self::assertFalse($asset->find_file('extra.css','css','nested'));
        $asset->remove_path($this->public.'css','css');self::assertFalse($asset->get_file('public.css','css'));
        $asset->add_path('',null);$asset->add_path($this->root.'other','newtype')->remove_path($this->root.'other','newtype');
        self::assertFalse($asset->find_file('absent','newtype'));
    }
    public function testPublicAssetsUseDocrootRelativeUrlsAndStableMtime(): void {
        $asset=$this->asset(['paths'=>[$this->public],'url'=>'https://example.test/','add_mtime'=>true]);
        $relative=substr($this->public,strlen(DOCROOT)).'css/public.css';
        self::assertSame('https://example.test/'.$relative,$asset->get_file('public.css','css'));
        self::assertStringContainsString('href="https://example.test/'.$relative.'?1700000000"',$asset->css('public.css'));
    }
    public function testDeferredGroupsAreOrderedByTypeAndSuppressDuplicateFiles(): void {
        $asset=$this->asset(['auto_render'=>false]);
        self::assertSame($asset,$asset->js('site.js'));self::assertSame($asset,$asset->css(['site.css'],['media'=>'screen']));$asset->css(['site.css'],['media'=>'print'],null,true);
        $output=$asset->render();self::assertSame(1,substr_count($output,'site.css'));self::assertStringContainsString('media="screen"',$output);self::assertStringNotContainsString('media="print"',$output);self::assertLessThan(strpos($output,'<script'),strpos($output,'<link'));
        self::assertSame('',$asset->render('missing'));self::assertSame('',$asset->render(false));
    }
    public function testRawInlineAndExternalAssetsRenderWithoutNetworkRequests(): void {
        $asset=$this->asset();self::assertStringContainsString("\nbody{color:red}\n",$asset->css('site.css',[],null,true));
        self::assertStringContainsString("\ninline{}\n",$asset->css('inline{}',[],null,true));
        self::assertStringContainsString('src="https://cdn.example.test/app.js"',$asset->js('https://cdn.example.test/app.js'));
        self::assertStringContainsString('alt=""',$asset->img('//cdn.example.test/logo.svg'));
        $remote=$this->asset(['paths'=>['remote/'],'url'=>'data://text/plain,','always_resolve'=>false]);
        self::assertStringContainsString('href="data://text/plain,remote/css/site.css"',$remote->css('site.css'));
        self::assertStringContainsString("\nremote/css/site.css\n",$remote->css('site.css',[],null,true));
        $resolved=$this->asset(['url'=>'https://other.example.test/','always_resolve'=>true]);self::assertStringContainsString('site.css',$resolved->css('site.css'));
    }
    public function testCustomRendererReceivesInlineContentAndAttributes(): void {
        $asset=$this->asset();$asset->add_type('custom',$this->root,static fn($file,$attr,$inline)=>json_encode([$file,$attr,$inline]));
        self::assertSame('["content",{"flag":"yes"},true]',$asset->custom('content',['flag'=>'yes'],null,true));
        self::assertSame('["https:\\/\\/cdn.example.test\\/file",[],false]',$asset->custom('https://cdn.example.test/file'));
    }
    public function testInvalidCustomRendererAndUnknownAssetMethodsFailClearly(): void {
        $asset=$this->asset();try{$asset->add_type('invalid',null,'strtoupper');self::fail('Renderer must be closure');}catch(\OutOfBoundsException $error){self::assertStringContainsString('Closure',$error->getMessage());}
        $this->expectException(\BadMethodCallException::class);$asset->unknownAssetType('file');
    }
    public function testUnknownAssetRendererRejectsExplicitGroupEntry(): void {
        $this->expectException(\OutOfBoundsException::class);$this->asset()->render([['type'=>'unregistered','file'=>'https://example.test/file','attr'=>[],'raw'=>false]]);
    }
    public function testMissingAssetsCanBeSkippedOrReported(): void {
        self::assertSame('',$this->asset(['fail_silently'=>true])->css('missing.css'));
        $this->expectException(\FuelException::class);$this->asset()->css('missing.css');
    }
    public function testEqualFilenamesRemainDistinctAcrossAssetTypes(): void {
        $asset=$this->asset(['auto_render'=>false]);$asset->js('literal',[],'mixed',true);$asset->css('literal',[],'mixed',true);
        $output=$asset->render('mixed');self::assertStringContainsString('<style',$output);self::assertStringContainsString('<script',$output);self::assertSame(2,substr_count($output,'literal'));
    }
}

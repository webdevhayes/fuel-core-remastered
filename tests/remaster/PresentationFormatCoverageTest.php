<?php
use PHPUnit\Framework\TestCase;
class Presenter_Coverageboundary extends Presenter
{
    public static function createDefault(){return new static('view');}
    public function activeRequest(){return $this->request();}
    public function fail(){throw new CoveragePresenterHandledException('view failed');}
}
class CoveragePresenterHandledException extends RuntimeException
{
    public static bool $handled=false;
    public function handle(){self::$handled=true;}
}
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class PresentationFormatCoverageTest extends TestCase
{
    public function testPresenterDelegatesViewStateReferencesFiltersAndLifecycle(): void
    {
        $path=FUEL_TEST_TMP.'presenter/';mkdir($path.'views/presenter',0700,true);file_put_contents($path.'views/presenter/coverageboundary.php','<?= $message ?? "empty" ?>');
        Finder::instance()->add_path($path,-1);$presenter=Presenter_Coverageboundary::createDefault();
        self::assertInstanceOf(View::class,$presenter->get_view());self::assertNull($presenter->activeRequest());
        $presenter->message='hello';self::assertSame('hello',$presenter->message);self::assertTrue(isset($presenter->message));
        self::assertSame('fallback',$presenter->get('missing','fallback'));unset($presenter->message);self::assertFalse(isset($presenter->message));
        $ref='bound';self::assertSame($presenter,$presenter->bind('message',$ref));$ref='changed';self::assertSame('changed',$presenter->get('message'));
        self::assertSame($presenter,$presenter->set_safe('message','<b>safe</b>'));self::assertSame('<b>safe</b>',(string)$presenter);
        $presenter->auto_filter(false);self::assertFalse($presenter->auto_filter());
        $view=View::forge('presenter/coverageboundary',['message'=>'swapped']);$presenter->set_view($view);self::assertSame($view,$presenter->get_view());
        self::assertSame('swapped',$presenter->render());
        $presenter->set_view('presenter/coverageboundary');self::assertSame('swapped',$presenter->get('message'));
        $broken=Presenter::forge('coverageboundary','fail',false,'presenter/coverageboundary');self::assertSame('',(string)$broken);self::assertTrue(CoveragePresenterHandledException::$handled);
    }
    public function testNamespacedPresentersAndFinderFollowAnActualModuleRequest(): void
    {
        $root=FUEL_TEST_TMP.'presenter-modules/';$module=$root.'coveragepresenters/';mkdir($module.'views',0700,true);mkdir($module.'classes/controller',0700,true);
        file_put_contents($module.'classes/controller/catalog.php','<?php namespace Coveragepresenters; class Controller_Catalog {}');
        file_put_contents($module.'views/coverageboundary.php','module');Config::set('module_paths',[$root]);Module::load('coveragepresenters');
        class_alias(Presenter_Coverageboundary::class,'Coveragepresenters\\Presenter_Coverageboundary');
        $request=Request::forge('coveragepresenters/catalog',false);Request::active($request);
        self::assertSame('coveragepresenters',$request->module);
        self::assertInstanceOf(Presenter_Coverageboundary::class,Presenter::forge('coverageboundary'));
        self::assertInstanceOf(Presenter_Coverageboundary::class,Presenter::forge('coveragepresenters::coverageboundary'));
        $finder=Finder::forge([APPPATH,COREPATH]);self::assertContains($module.'views/coverageboundary.php',$finder->list_files('views'));
        self::assertSame($module.'views/coverageboundary.php',$finder->locate('views','coverageboundary','.php',false,false));
        self::assertSame($module.'views/coverageboundary.php',$finder->locate('views','coverageboundary','.php',false,false,true));
    }
    public function testMissingPresenterFailsWithItsResolvedClassName(): void
    {
        $this->expectException(OutOfBoundsException::class);Presenter::forge('coverage_missing_presenter');
    }
    public function testFormatCoversScalarXmlNullElementsCsvShapesJsonpAndJsonFailures(): void
    {
        self::assertStringContainsString('<item>hello</item>',Format::forge('hello')->to_xml(null,null,'item'));
        self::assertStringContainsString('<nil/>',Format::forge(['nil'=>null])->to_xml());
        self::assertSame(['empty'=>null],Format::forge('<root><empty/></root>','xml')->to_array());
        self::assertSame('"name","age"'."\n".'"Ada","42"',Format::forge((object)['name'=>'Ada','age'=>42])->to_csv());
        self::assertSame('"name","age"'."\n".'"Ada","42"',Format::forge([['name','age'],['Ada',42]])->to_csv());
        $_GET=[];self::assertSame('response({"ok":true})',Format::forge(['ok'=>true])->to_jsonp());self::assertSame('chosen({"ok":true})',Format::forge(['ok'=>true])->to_jsonp(null,false,'chosen'));
        self::assertFalse(Format::forge(["bad"=>"\xff"])->to_json(null,true));
        $this->expectException(FuelException::class);Format::forge('input','unsupported');
    }
    public function testYamlUsesTheRealBundledSpycParser(): void
    {
        $yaml=Format::forge(['title'=>'example','nested'=>['count'=>2]])->to_yaml();
        self::assertSame(['title'=>'example','nested'=>['count'=>2]],Format::forge($yaml,'yaml')->to_array());
    }
    public function testYamlInputLoadsItsRealParserWhenItHasNotAlreadyBeenUsed(): void
    {
        self::assertSame(['title'=>'first import'],Format::forge("title: first import\n",'yaml')->to_array());
    }
    public function testOrmConversionUsesTheRealModelNativeArrayContract(): void
    {
        $orm=getenv('FUEL_ORM_PATH') ?: dirname(rtrim(COREPATH,DS)).'/fuel-orm-remastered/';
        self::assertFileExists(rtrim($orm,DS).DS.'bootstrap.php','Install sibling ORM or set FUEL_ORM_PATH.');Package::load('orm',rtrim($orm,DS).DS);
        require_once rtrim($orm,DS).DS.'classes/model.php';
        $model=new class(['id'=>1,'name'=>'actual ORM'],false,null,false) extends Orm\Model {protected static $_properties=['id','name'];protected static $_observers=[];};
        self::assertSame(['id'=>1,'name'=>'actual ORM'],Format::forge($model)->to_array());
    }
    public function testMarkdownUsesTheRealComposerParserAndExposesItsConfiguration(): void
    {
        self::assertTrue(class_exists('Michelf\\MarkdownExtra'),'Install locked michelf/php-markdown dependency.');Markdown::_init();
        self::assertInstanceOf(Michelf\MarkdownExtra::class,Markdown::instance());self::assertStringContainsString('<strong>bold</strong>',Markdown::parse('**bold**'));
    }
}

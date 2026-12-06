<?php
use PHPUnit\Framework\TestCase;
class CoverageLoaderInitializer extends Autoloader
{
    public static function initializeExplicitClass($class){static::init_class($class);}
}
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class LoaderBoundaryCoverageTest extends TestCase
{
    private string $root;
    protected function setUp(): void {$this->root=FUEL_TEST_TMP.'loader-boundary-'.bin2hex(random_bytes(5)).DS;mkdir($this->root,0700,true);}
    protected function tearDown(): void
    {
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $file){$file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());}rmdir($this->root);
    }
    private function directory(string $name): string {$path=$this->root.$name.DS;mkdir($path,0700,true);return $path;}
    public function testEmptyPackageAndModuleDirectoriesProduceEmptyLists(): void
    {
        Config::set('package_paths',[$this->root]);Config::set('module_paths',[$this->root]);
        self::assertSame([],Package::installed());self::assertSame([],Module::installed());
        self::assertFalse(Package::installed('absent'));self::assertFalse(Module::installed('absent'));
    }
    public function testInstalledPackagesAndModulesAreRecognizedByName(): void
    {
        $this->directory('coverageinstalled');Config::set('package_paths',[$this->root]);Config::set('module_paths',[$this->root]);
        self::assertContains('coverageinstalled',Package::installed());self::assertTrue(Package::installed('Coverageinstalled'));
        self::assertContains('coverageinstalled',Module::installed());self::assertTrue(Module::installed('Coverageinstalled'));
        self::assertFalse(Package::installed('absent'));self::assertFalse(Module::installed('absent'));
    }
    public function testPackagesLoadInBatchesExposePathsAndUnloadFromFinder(): void
    {
        $first=$this->directory('coveragepkgfirst');$second=$this->directory('coveragepkgsecond');
        file_put_contents($first.'bootstrap.php','<?php $GLOBALS["coverage_package_boots"][]="first";');file_put_contents($second.'bootstrap.php','<?php $GLOBALS["coverage_package_boots"][]="second";');
        Config::set('package_paths',[$this->root]);
        self::assertSame($first,Package::exists('coveragepkgfirst'));self::assertFalse(Package::exists('absent'));
        self::assertTrue(Package::load(['coveragepkgfirst','coveragepkgsecond'=>$second]));self::assertSame(['first','second'],$GLOBALS['coverage_package_boots']);
        self::assertFalse(Package::load('coveragepkgfirst'));self::assertSame($second,Package::exists('coveragepkgsecond'));self::assertArrayHasKey('Coveragepkgfirst',Package::loaded());
        Package::unload('coveragepkgfirst');self::assertFalse(Package::loaded('coveragepkgfirst'));self::assertNotContains($first,Finder::instance()->paths());
        $this->expectException(PackageNotFoundException::class);Package::load('absent',$this->root.'absent');
    }
    public function testModulesLoadInBatchesAndExposeUnloadedPaths(): void
    {
        $first=$this->directory('coveragemodfirst');$second=$this->directory('coveragemodsecond');Config::set('module_paths',[$this->root]);
        self::assertSame($first,Module::exists('coveragemodfirst'));self::assertFalse(Module::exists('absent'));
        self::assertTrue(Module::load(['coveragemodfirst','coveragemodsecond'=>$second]));self::assertArrayHasKey('Coveragemodfirst',Module::loaded());
        self::assertSame($second,Module::exists('coveragemodsecond'));self::assertFalse(Module::load('coveragemodfirst'));
        Module::unload('coveragemodfirst');self::assertFalse(Module::loaded('coveragemodfirst'));
        $this->expectException(ModuleNotFoundException::class);Module::load('absent',$this->root.'absent');
    }
    public function testAutoloaderHandlesNamespacesAliasesInterfacesTraitsAndInitializers(): void
    {
        $path=$this->directory('classes');mkdir($path.'Mixed',0700,true);
        file_put_contents($path.'Mixed/Item.php','<?php namespace CoverageLoaderPsr\\Mixed; class Item {public static $initializations=0; public static function _init(){self::$initializations++;}}');
        Autoloader::add_namespace('CoverageLoaderPsr',$path,true);self::assertSame($path,Autoloader::namespace_path('CoverageLoaderPsr'));
        self::assertTrue(class_exists('CoverageLoaderPsr\\Mixed\\Item'));self::assertSame(1,CoverageLoaderPsr\Mixed\Item::$initializations);
        Autoloader::alias_to_namespace(CoverageLoaderPsr\Mixed\Item::class,'CoverageLoaderAlias');self::assertTrue(is_a('CoverageLoaderAlias\\Item',CoverageLoaderPsr\Mixed\Item::class,true));
        Autoloader::add_namespaces(['CoverageLoaderOther'=>$path]);Autoloader::add_core_namespace('CoverageLoaderCustom',false);Autoloader::add_core_namespace('CoverageLoaderPreferred',true);
        foreach(['Contract'=>'interface Contract {}','Reusable'=>'trait Reusable {}','CoreAlias'=>'class CoreAlias {}'] as $name=>$declaration){$file=$path.strtolower($name).'.php';file_put_contents($file,'<?php namespace CoverageLoaderCustom; '.$declaration);Autoloader::add_class('CoverageLoaderCustom\\'.$name,$file);}
        self::assertTrue(interface_exists('CoverageLoaderCustom\\Contract'));self::assertTrue(trait_exists('CoverageLoaderCustom\\Reusable'));
        self::assertTrue(class_exists('CoreAlias'));self::assertInstanceOf(CoverageLoaderCustom\CoreAlias::class,new CoreAlias());
        self::assertTrue(Autoloader::load('static::alreadyloaded'));self::assertFalse(Autoloader::namespace_path('absent'));
    }
    public function testAutoloaderReportsFilesWithoutTheirAdvertisedClassAndRecovers(): void
    {
        $file=$this->root.'wrong.php';file_put_contents($file,'<?php // no class');Autoloader::add_class('CoverageLoaderMissing',$file);
        try{Autoloader::load('CoverageLoaderMissing');self::fail('Missing class must be reported');}catch(Exception $error){self::assertStringContainsString('does not contain class',$error->getMessage());}
        Autoloader::_reset();self::assertFalse(Autoloader::load('CoverageLoaderAbsent'));
        $this->expectException(FuelException::class);CoverageLoaderInitializer::initializeExplicitClass('CoverageLoaderAbsent');
    }
}

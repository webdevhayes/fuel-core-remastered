<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ThemeLifecycleCoverageTest extends TestCase
{
    private string $root;
    private array $state;
    private array $frameworkState;
    private ?string $publicRoot=null;

    protected function setUp(): void
    {
        class_exists('Asset');
        $this->state = [\Config::$items, \Config::$loaded_files,
            (new \ReflectionProperty(\Config::class, 'itemcache'))->getValue(),
            (new \ReflectionProperty(\Theme::class, 'instances'))->getValue(),
            (new \ReflectionProperty(\Asset::class, '_instances'))->getValue(),
            (new \ReflectionProperty(\Asset::class, '_instance'))->getValue()];
        $this->frameworkState=[];
        foreach([[\Finder::class,'instance'],[\Module::class,'modules'],[\Autoloader::class,'namespaces'],[\Request::class,'active'],[\Request::class,'main']] as [$class,$property])$this->frameworkState[]=[$class,$property,($class===\Finder::class && (new \ReflectionProperty($class,$property))->getValue()!==null ? clone (new \ReflectionProperty($class,$property))->getValue() : (new \ReflectionProperty($class,$property))->getValue())];
        $this->root = FUEL_TEST_TMP.'theme-'.bin2hex(random_bytes(5)).DS;
        foreach (['active', 'fallback', 'bare'] as $name) { mkdir($this->root.$name, 0700, true); }
        file_put_contents($this->root.'active/page.php', '<?php echo $partials["body"];');
        file_put_contents($this->root.'active/part.php', 'active:<?php echo $value;');
        file_put_contents($this->root.'active/chrome.php', '[<?php echo $content; ?>]');
        file_put_contents($this->root.'fallback/fallback.php', 'fallback');
        file_put_contents($this->root.'active/themeinfo.php', '<?php return ["name"=>"Active", "active_only"=>"active"];');
        file_put_contents($this->root.'fallback/themeinfo.php', '<?php return ["name"=>"Fallback", "fallback_only"=>"fallback"];');
    }

    protected function tearDown(): void
    {
        foreach($this->frameworkState as [$class,$property,$value])(new \ReflectionProperty($class,$property))->setValue(null,$value);
        if($this->publicRoot!==null){$files=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->publicRoot,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);foreach($files as $file)$file->isDir()?rmdir($file->getPathname()):unlink($file->getPathname());rmdir($this->publicRoot);}
        [\Config::$items, \Config::$loaded_files] = $this->state;
        (new \ReflectionProperty(\Config::class, 'itemcache'))->setValue(null, $this->state[2]);
        (new \ReflectionProperty(\Theme::class, 'instances'))->setValue(null, $this->state[3]);
        (new \ReflectionProperty(\Asset::class, '_instances'))->setValue(null, $this->state[4]);
        (new \ReflectionProperty(\Asset::class, '_instance'))->setValue(null, $this->state[5]);
    }

    private function theme(array $extra = []): \Fuel\Core\Theme
    {
        return \Theme::forge($extra + ['paths' => [$this->root], 'active' => 'active', 'fallback' => 'fallback', 'view_ext' => '.php', 'assets_folder' => 'assets']);
    }

    public function testActiveFallbackViewsPartialsAndChromeRenderTogether(): void
    {
        $theme = $this->theme();
        self::assertSame('Active', $theme->get_info('name'));
        self::assertSame('fallback', $theme->get_info('fallback_only'));
        self::assertSame('default', $theme->get_info('missing', 'default'));
        self::assertSame('fallback', (string) $theme->view('fallback'));
        $template = $theme->set_template('page');
        self::assertSame($template, $theme->get_template());
        $part = $theme->set_partial('body', 'part');
        $part->set('value', 'value', false);
        self::assertSame($part, $theme->get_partial('body', 'part'));
        self::assertTrue($theme->has_partials('body'));
        self::assertSame(1, $theme->partial_count('body'));
        self::assertSame(0, $theme->partial_count('missing'));
        $chrome = $theme->set_chrome('body', 'chrome');
        self::assertSame($chrome, $theme->get_chrome('body'));
        $theme->set_order('body', ['part']);
        self::assertSame('[active:value]', (string) $theme->render());
        self::assertSame('[active:value]', (string) $theme);
        $theme->set_template($template);
        $theme->set_partial('body', $part, true);
        $theme->set_chrome('body', $chrome);
        self::assertSame('[active:value]', (string) $theme->render());
        self::assertSame('assets/active/icon.svg', $theme->asset_path('icon.svg'));
    }

    public function testThemeDiscoveryMetadataAndInstanceCaching(): void
    {
        $theme = $this->theme();
        self::assertSame(['active', 'bare', 'fallback'], $theme->all());
        self::assertSame($this->root.'active/', $theme->find('active'));
        self::assertFalse($theme->find('missing'));
        self::assertSame('Fallback', $theme->get_info('name', null, 'fallback'));
        self::assertSame(['name' => 'Active', 'active_only' => 'active'], $theme->get_info());
        self::assertSame([], $theme->load_info('bare'));
        $theme->set_info('changed', 'stored')->set_info('fallback_changed', 'stored fallback', 'fallback');
        self::assertTrue($theme->save_info());
        self::assertTrue($theme->save_info('fallback'));
        self::assertSame('stored', $theme->load_info()['changed']);
        self::assertSame('stored fallback', $theme->load_info('fallback')['fallback_changed']);
        self::assertSame($theme, $theme->use_modules('module'));
        self::assertSame($theme, $theme->use_modules(false));
        $config = ['paths' => [$this->root], 'active' => 'active', 'fallback' => 'fallback', 'view_ext' => '.php'];
        self::assertSame(\Theme::instance('coverage-theme', $config), \Theme::instance('coverage-theme'));
        self::assertSame('active', $theme->active()['name']);
        self::assertSame('fallback', $theme->fallback()['name']);
        self::assertSame('bare', $theme->active('bare')['name']);
        self::assertSame('active', $theme->fallback('active')['name']);
    }

    public function testArrayThemeConfigurationUsesItsDeclaredPath(): void
    {
        $theme = $this->theme(['active' => ['name' => 'active', 'path' => $this->root.'active/']]);
        self::assertSame('Active', $theme->get_info('name'));
        self::assertSame($this->root.'active/', $theme->active()['path']);
    }

    public static function invalidOperations(): iterable
    {
        yield ['get_template', []];
        yield ['get_partial', ['body', 'missing']];
        yield ['get_chrome', ['missing']];
        yield ['active', ['missing']];
        yield ['active', [['name' => 'missing']]];
        yield ['load_info', ['missing']];
        yield ['save_info', ['missing']];
    }

    #[DataProvider('invalidOperations')]
    public function testInvalidThemeOperationsFailClearly(string $method, array $arguments): void
    {
        $theme = $this->theme();
        $this->expectException(\ThemeException::class);
        $theme->$method(...$arguments);
    }

    public function testMissingRequiredMetadataFailsClearly(): void
    {
        $this->expectException(\ThemeException::class);
        $this->theme(['active' => 'bare', 'require_info_file' => true]);
    }

    public function testNonexistentThemeSearchPathFailsClearly(): void
    {
        $this->expectException(\FuelException::class);
        $this->theme()->add_path($this->root.'missing');
    }
    public function testDefaultConfigurationAndLiteralPartialsRenderInSectionOrder(): void {
        \Config::load('theme',true);\Config::set('theme',['paths'=>[$this->root],'active'=>'active','fallback'=>'fallback','view_ext'=>'.php']);
        $theme=\Theme::forge();self::assertSame('active',$theme->active()['name']);
        self::assertSame($theme->asset,\Asset::instance('theme_oid_'.strval(spl_object_id($theme))));
        file_put_contents($this->root.'active/literal.php','<?php echo $partials["body"];');
        $theme->set_template('literal');$theme->set_partial('body',new ThemeCoverageLiteralPartial('literal'));
        $theme->set_order('empty',-1);self::assertSame('literal',(string)$theme->render());
        $theme->set_order('body',1);self::assertFalse($theme->has_partials('absent'));
    }
    public function testUninitializedThemeOperationsRequireAnActiveTheme(): void {
        $theme=(new \ReflectionClass(\Theme::class))->newInstanceWithoutConstructor();
        foreach(['view','asset_path'] as $method){try{$theme->$method('missing');self::fail('An active theme is required');}catch(\ThemeException $error){self::assertStringContainsString('active theme',$error->getMessage());}}
        $this->expectException(\ThemeException::class);$theme->render();
    }
    public function testPresenterAndViewmodelUseActualThemeViews(): void {
        file_put_contents($this->root.'active/theme_coverage.php','<?php echo $value;');
        if(!class_exists('Presenter_Theme_Coverage',false))class_alias(ThemeCoveragePresenter::class,'Presenter_Theme_Coverage');
        if(!class_exists('View_Theme_Coverage',false))class_alias(ThemeCoverageViewmodel::class,'View_Theme_Coverage');
        if(!class_exists('Coverage_theme_module\\Presenter_Theme_Coverage',false))class_alias(ThemeCoveragePresenter::class,'Coverage_theme_module\\Presenter_Theme_Coverage');
        $theme=$this->theme();self::assertSame('presented',(string)$theme->presenter('theme_coverage'));self::assertSame('viewmodel',(string)$theme->viewmodel('theme_coverage'));
        self::assertSame('presented',(string)$theme->presenter('coverage_theme_module::theme_coverage'));
        self::assertSame('active:presented',(string)$theme->presenter('theme_coverage','view',false,'part'));
    }
    public function testModuleViewsAndPrefixedOverridesResolveFromActualDirectories(): void {
        $module=$this->root.'module/';mkdir($module.'classes',0700,true);mkdir($module.'themes/active',0700,true);file_put_contents($module.'themes/active/moduleview.php','module override');
        \Module::load('coverage_theme_module',$module);$theme=$this->theme();self::assertSame('module override',(string)$theme->view('coverage_theme_module::moduleview.php'));
        $request=(new \ReflectionClass(\Request::class))->newInstanceWithoutConstructor();$request->module='coverage_theme_module';\Request::active($request);
        $theme->use_modules(true);self::assertSame('module override',(string)$theme->view('moduleview'));
        mkdir($this->root.'active/prefix/coverage_theme_module',0700,true);file_put_contents($this->root.'active/prefix/coverage_theme_module/prefixed.php','prefixed override');
        $theme->use_modules('prefix');self::assertSame('prefixed override',(string)$theme->view('prefixed'));
        \Request::active(null);$theme->use_modules(true);self::assertSame('active:value',(string)$theme->view('part',['value'=>'value'],false));
    }
    public function testFinderBackedThemesAndExplicitAssetConfiguration(): void {
        $finder=\Finder::forge([$this->root]);(new \ReflectionProperty(\Finder::class,'instance'))->setValue(null,$finder);
        $theme=$this->theme(['active'=>['name'=>'finder','path'=>'active/','find_file'=>true,'info'=>[],'asset_base'=>false,'asset_path'=>$this->root.'assets/']]);
        self::assertSame('active:value',(string)$theme->view('part.php',['value'=>'value'],false));self::assertSame('active/icon.svg',$theme->asset_path('icon.svg'));
        $remote=$this->theme(['active'=>['name'=>'remote','path'=>$this->root.'active/','info'=>[],'asset_base'=>'https://cdn.example.test/theme/','asset_path'=>'https://cdn.example.test/theme/']]);
        self::assertSame('https://cdn.example.test/theme/icon.svg',$remote->asset_path('icon.svg'));
        self::assertSame(['name'=>'Fallback','fallback_only'=>'fallback'],$remote->get_info(null,null,'fallback'));
    }
    public function testThemesInsideDocrootUseTheirOwnAssetDirectory(): void {
        $this->publicRoot=DOCROOT.'theme-coverage-'.bin2hex(random_bytes(4)).DS;mkdir($this->publicRoot.'active/assets',0700,true);
        $theme=\Theme::forge(['paths'=>[$this->publicRoot],'active'=>'active','fallback'=>'active','assets_folder'=>'assets']);
        self::assertSame(substr($this->publicRoot,strlen(DOCROOT)).'active/assets/icon.svg',$theme->asset_path('icon.svg'));
    }
    public function testCustomThemeFinderCanRejectMissingMetadataOnSave(): void {
        $config=['paths'=>[$this->root],'active'=>['name'=>'custom','path'=>$this->root.'active/','info'=>[]],'fallback'=>['name'=>'custom','path'=>$this->root.'active/','info'=>[]]];
        $theme=ThemeCoverageMissingInfoTheme::forge($config);$this->expectException(\ThemeException::class);$this->expectExceptionMessage('missing');$theme->save_info();
    }
    public function testSavingMetadataRejectsAnExplicitlyUnavailableThemePath(): void {
        $theme=$this->theme(['active'=>['name'=>'unavailable','path'=>false,'info'=>[],'asset_base'=>'assets/','asset_path'=>'assets/']]);
        $this->expectException(\ThemeException::class);$theme->save_info();
    }
    public function testThemeStringRenderingDelegatesHandledExceptionsAndReturnsEmptyString(): void {
        ThemeCoverageHandledException::$handled=false;
        $theme=ThemeCoverageFailureTheme::forge(['paths'=>[$this->root],'active'=>'active','fallback'=>'fallback','view_ext'=>'.php']);
        self::assertSame('',(string)$theme);self::assertTrue(ThemeCoverageHandledException::$handled);
    }
    public function testMissingThemeFilenamesArePassedBackForStandardViewResolution(): void {
        $method=new \ReflectionMethod(\Theme::class,'find_file');$theme=$this->theme();
        self::assertSame('missing.file',$method->invoke($theme,'missing.file'));self::assertSame('',$method->invoke($theme,''));
    }
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testWindowsAssetPathsNormalizeSeparatorsWithoutChangingPublicUrls(): void {
        define('Fuel\Core\DS',chr(92));
        $config=['name'=>'windows','path'=>'C:/themes/windows/','info'=>[],'asset_base'=>'assets/windows/','asset_path'=>'C:/themes/windows/assets/'];
        $theme=\Theme::forge(['paths'=>[],'active'=>$config,'fallback'=>$config]);
        self::assertSame('C:\themes\windows\assets\\',$theme->active()['asset_path']);self::assertSame('assets/windows/icon.svg',$theme->asset_path('icon.svg'));
    }
}

final class ThemeCoverageLiteralPartial {public function __construct(private string $value){} public function __toString(){return $this->value;}}
final class ThemeCoveragePresenter extends \Presenter {public function view(){$this->value='presented';}}
final class ThemeCoverageViewmodel extends \Viewmodel {public function view(){$this->value='viewmodel';}}
final class ThemeCoverageMissingInfoTheme extends \Theme {protected function find_file($view,$themes=null){return false;}}
final class ThemeCoverageHandledException extends \ThemeException {public static bool $handled=false;public function handle(){self::$handled=true;return true;}}
final class ThemeCoverageFailureTheme extends \Theme {public function render(){throw new ThemeCoverageHandledException('fixture render failure');}}

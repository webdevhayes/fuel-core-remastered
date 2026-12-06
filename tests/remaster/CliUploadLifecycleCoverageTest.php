<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\TestCase;
use Fuel\Core\CliLifecycleBoundary as CliBoundary;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CliUploadLifecycleCoverageTest extends TestCase
{
    private function cli(): array
    {
        require_once __DIR__.'/fixtures/cli_lifecycle_boundary.php';
        if(!class_exists(\Fuel\Core\Cli::class,false)) { require COREPATH.'classes/cli.php'; }
        if(!class_exists('Cli',false)) { class_alias(\Fuel\Core\Cli::class,'Cli'); }
        $_SERVER['argc']=4; $_SERVER['argv']=['test','command','--name=Ada','-v'];
        \Cli::_init();
        $stdout=fopen('php://temp','w+'); $stderr=fopen('php://temp','w+');
        \Cli::stdout($stdout); \Cli::stderr($stderr);
        return [$stdout,$stderr];
    }
    public function testCliOptionsStreamsColorsAndControlOutput(): void
    {
        [$stdout,$stderr]=$this->cli();
        self::assertSame('command',\Cli::option(1)); self::assertSame('Ada',\Cli::option('name')); self::assertTrue(\Cli::option('v'));
        self::assertSame('fallback',\Cli::option('missing',static fn()=>'fallback'));
        \Cli::set_option('injected','value'); self::assertSame('value',\Cli::option('injected')); \Cli::set_option('injected'); self::assertNull(\Cli::option('injected')); \Cli::set_option('missing');
        \Cli::write(['first','second']); \Cli::write('color','red','blue'); \Cli::error(['one','two'],null); \Cli::error('error','green','black'); \Cli::new_line(2); \Cli::clear_screen();
        rewind($stdout); $output=stream_get_contents($stdout);
        self::assertStringContainsString("first\nsecond\n",$output); self::assertStringContainsString("\033[0;31m\033[44mcolor\033[0m",$output); self::assertStringContainsString("\033[H\033[2J",$output);
        rewind($stderr); self::assertStringContainsString("one\ntwo\n",stream_get_contents($stderr));
        self::assertSame("\033[1;37m\033[4munderlined\033[0m",\Cli::color('underlined','white',null,'underline'));
        \Cli::$nocolor=true; self::assertSame('plain',\Cli::color('plain','red')); \Cli::$nocolor=false;
        self::assertSame($stdout,\Cli::stdout()); self::assertSame($stderr,\Cli::stderr());
        $file=FUEL_TEST_TMP.'tmp/cli-output.txt'; \Cli::stdout($file); \Cli::write('file'); self::assertSame("file\n",file_get_contents($file));
        $errorFile=FUEL_TEST_TMP.'tmp/cli-error.txt'; \Cli::stderr($errorFile); \Cli::error('file',null); self::assertSame("file\n",file_get_contents($errorFile));
        $before=ob_get_level(); ob_start(); try { \Cli::beep(2); $bells=ob_get_contents(); } finally { while(ob_get_level()>$before) { ob_end_clean(); } } self::assertSame("\x07\x07",$bells);
    }
    public function testCliInputPromptsRetryDefaultsRequiredAndOptions(): void
    {
        [$stdout]=$this->cli();
        \Cli::$readline_support=true;
        CliBoundary::$input=['answer']; self::assertSame('answer',\Cli::input('Question: '));
        self::assertSame(['readline','Question: '],CliBoundary::$calls[0]);
        CliBoundary::$input=["\n"];
        self::assertSame('white',\Cli::prompt('Color','white'));
        CliBoundary::$input=['bad','yes']; self::assertSame('yes',\Cli::prompt('Ready',['yes','no']));
        CliBoundary::$input=['','required']; self::assertSame('required',\Cli::prompt('Name',true));
        CliBoundary::$input=['no']; self::assertSame('no',\Cli::prompt(['yes','no']));
        CliBoundary::$input=['free']; self::assertSame('free',\Cli::prompt('Any input'));
        CliBoundary::$input=['key']; self::assertSame('key',\Cli::prompt());
        \Cli::$readline_support=false; CliBoundary::$input=["standard\n"];
        $before=ob_get_level(); ob_start(); try { self::assertSame("standard\n",\Cli::input('prefix')); $prefix=ob_get_contents(); } finally { while(ob_get_level()>$before) { ob_end_clean(); } }
        self::assertSame('prefix',$prefix);
        rewind($stdout); $output=stream_get_contents($stdout);
        self::assertStringContainsString('Default: "white"',$output); self::assertStringContainsString('not a valid option',$output); self::assertStringContainsString('This is required.',$output);
    }
    public function testCliWaitAndSpawnUseExternalBoundariesWithoutCommandsOrDelays(): void
    {
        [$stdout]=$this->cli();
        \Cli::$readline_support=true; CliBoundary::$input=['key'];
        \Cli::wait(2,true); \Cli::wait(3); \Cli::wait(); \Cli::spawn('example --flag','output.log');
        self::assertContains(['sleep',1],CliBoundary::$calls); self::assertContains(['sleep',3],CliBoundary::$calls);
        self::assertContains(['popen','example --flag > output.log &','r'],CliBoundary::$calls);
        self::assertFalse(\Cli::is_windows());
        CliBoundary::$windows=true; self::assertTrue(\Cli::is_windows());
        self::assertSame('plain',\Cli::color('plain','red'));
        $_SERVER['ANSICON']='1'; self::assertSame("\033[0;31mansi\033[0m",\Cli::color('ansi','red'));
        \Cli::clear_screen(); \Cli::spawn('example --flag');
        self::assertContains(['popen','start /b example --flag','r'],CliBoundary::$calls);
        rewind($stdout); self::assertStringContainsString('2... 1... ',stream_get_contents($stdout));
    }
    #[DataProvider('invalidColors')]
    public function testCliRejectsUnknownColors(string $foreground,?string $background): void
    {
        $this->cli(); $this->expectException(\FuelException::class); \Cli::color('text',$foreground,$background);
    }
    public static function invalidColors(): array { return [['unknown',null],['red','unknown']]; }
    public function testCliCannotInitializeOutsideCommandLine(): void
    {
        $this->cli(); \Fuel::$is_cli=false;
        $this->expectException(\Exception::class); \Cli::_init();
    }
    private function upload(string $provider='modern',bool $auto=true): \FuelUploadLifecycle\Provider
    {
        require_once __DIR__.'/fixtures/upload_lifecycle_provider.php';
        $class=$provider==='modern'?'Fuel\\Upload\\Upload':'FuelPHP\\Upload\\Upload';
        class_alias(\FuelUploadLifecycle\Provider::class,$class);
        \Config::load('upload',true); \Config::set('upload.auto_process',$auto);
        require_once COREPATH.'classes/upload.php';
        if(!class_exists('Upload',false)) { class_alias(\Fuel\Core\Upload::class,'Upload'); }
        \Upload::_init();
        return \Upload::instance();
    }
    private function file(string $field,bool $valid=true): \FuelUploadLifecycle\File
    {
        $source=FUEL_TEST_TMP.'tmp/upload-source-'.bin2hex(random_bytes(6)).'.txt'; file_put_contents($source,'uploaded');
        return new \FuelUploadLifecycle\File(['element'=>$field,'tmp_name'=>$source,'filename'=>'saved.txt','path'=>FUEL_TEST_TMP.'tmp/','name'=>'original.txt','size'=>8,'mimetype'=>'text/plain'],$valid,$valid?[]:[new \FuelUploadLifecycle\Error(101,'too large')]);
    }
    public function testUploadProviderConfigurationFileShapeAndValidation(): void
    {
        $provider=$this->upload('modern',false);
        self::assertSame('\\Upload::lang_callback',$provider->config['langCallback']); self::assertSame(1,$provider->processCalls);
        self::assertFalse(\Upload::is_valid()); self::assertFalse(\Upload::move_callback('from','to'));
        $valid=$this->file('documents.resume'); $invalid=$this->file('documents.invalid',false);
        \FuelUploadLifecycle\Provider::$files=[$valid,$invalid];
        self::assertTrue(\Upload::is_valid());
        $data=\Upload::get_files('documents:resume');
        self::assertSame('documents:resume',$data['field']); self::assertSame($valid->data['tmp_name'],$data['file']); self::assertSame('saved.txt',$data['saved_as']); self::assertSame(FUEL_TEST_TMP.'tmp/',$data['saved_to']); self::assertFalse($data['error']); self::assertSame([],$data['errors']);
        self::assertCount(1,\Upload::get_files());
        self::assertSame([['error'=>101,'message'=>'too large']],\Upload::get_errors(0)['errors']);
        self::assertSame('documents:invalid',\Upload::get_errors('documents:invalid')['field']); self::assertCount(1,\Upload::get_errors());
        \Upload::process(['max_size'=>10]); self::assertSame(1,$valid->validations); self::assertSame(1,$invalid->validations); self::assertSame(10,$valid->config['max_size']);
        $callback=static fn()=>true; \Upload::register('before',$callback); \Upload::register('after',$callback); \Upload::register('validate',$callback);
        self::assertSame(['before_save'=>$callback,'after_save'=>$callback,'after_validation'=>$callback],$provider->events);
        self::assertSame('',\Upload::lang_callback(999)); self::assertNotSame('',\Upload::lang_callback(1));
    }
    public function testUploadSaveSelectsFilesAndForwardsPathOverrides(): void
    {
        $provider=$this->upload(); self::assertSame(0,$provider->processCalls);
        $first=$this->file('first'); $second=$this->file('second'); $third=$this->file('third');
        \FuelUploadLifecycle\Provider::$files=[$first,$second,$third];
        \Upload::save(FUEL_TEST_TMP.'tmp/destination/',1,1,[2]);
        self::assertSame(0,$first->saves); self::assertSame(1,$second->saves); self::assertSame(1,$third->saves); self::assertSame(FUEL_TEST_TMP.'tmp/destination/',$second->config['path']);
        \Upload::save(); self::assertSame(1,$first->saves); self::assertSame(2,$second->saves);
    }
    public function testUploadLegacyProviderAndMissingProviderGuard(): void
    {
        $provider=$this->upload('legacy'); self::assertInstanceOf(\FuelUploadLifecycle\Provider::class,$provider);
        self::assertSame([] ,\Upload::get_files()); self::assertSame([],\Upload::get_errors());
    }
    public function testUploadMissingDependencyExplainsRequiredInstallation(): void
    {
        $this->expectException(\FuelException::class); $this->expectExceptionMessage('composer');
        \Fuel\Core\Upload::_init();
    }
    public function testUploadApplicationFtpFactoryCanDisableTransfers(): void
    {
        require __DIR__.'/fixtures/upload_lifecycle_ftp_override.php';
        $provider=$this->upload();
        \Upload::with_ftp([]);
        self::assertNull($provider->config['moveCallback']);
        self::assertFalse(\Upload::move_callback('source','target'));
    }
    public function testUploadFtpMoveCallbackIsCallableAndForwardsConfiguredTransfer(): void
    {
        require __DIR__.'/fixtures/ftp_lifecycle_boundary.php';
        $provider=$this->upload();
        $file=$this->file('document'); \FuelUploadLifecycle\Provider::$files=[$file];
        \Config::set('upload.ftp_mode','ascii'); \Config::set('upload.ftp_permissions',0600);
        \Upload::with_ftp(['hostname'=>'example.test']);
        self::assertTrue(is_callable($provider->config['moveCallback']));
        \Upload::save();
        self::assertSame(1,$file->saves);
        self::assertSame('uploaded',\Fuel\Core\FtpLifecycleBoundary::$files[FUEL_TEST_TMP.'tmp/saved.txt']);
        self::assertSame(\Upload::instance(),$provider);
    }
}

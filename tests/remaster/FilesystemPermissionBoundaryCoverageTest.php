<?php
require_once __DIR__.'/FinderCacheLifecycleCoverageTest.php';
use PHPUnit\Framework\TestCase;
/** A real disk-backed filesystem transport which declines chmod metadata changes. */
class CoveragePermissionFilesystem
{
    public $context;
    public static bool $annotated=false;
    private $stream;
    private static function native($path){return substr($path,strlen('coveragepermissions://'));}
    public function url_stat($path,$flags){return @stat(self::native($path));}
    public function mkdir($path,$mode,$options){return mkdir(self::native($path),$mode,(bool)($options&STREAM_MKDIR_RECURSIVE));}
    public function stream_open($path,$mode,$options,&$opened_path){$this->stream=fopen(self::native($path),$mode);return is_resource($this->stream);}
    public function stream_read($count){return fread($this->stream,$count);}
    public function stream_write($data){return fwrite($this->stream,$data);}
    public function stream_eof(){return feof($this->stream);}
    public function stream_tell(){return ftell($this->stream);}
    public function stream_seek($offset,$whence=SEEK_SET){return fseek($this->stream,$offset,$whence)===0;}
    public function stream_stat(){return fstat($this->stream);}
    public function stream_flush(){return fflush($this->stream);}
    public function stream_lock($operation){return flock($this->stream,$operation);}
    public function stream_close(){fclose($this->stream);}
    public function stream_metadata($path,$option,$value){if($option===STREAM_META_ACCESS)throw new PhpErrorException((self::$annotated?'Application filesystem failure: ':'').'chmod(): this transport does not support permission changes');return false;}
}
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class FilesystemPermissionBoundaryCoverageTest extends TestCase
{
    protected function setUp(): void {stream_wrapper_register('coveragepermissions',CoveragePermissionFilesystem::class);}
    protected function tearDown(): void {stream_wrapper_unregister('coveragepermissions');}
    private function errors(bool $annotated=false): void
    {
        set_error_handler(static function($severity,$message,$file,$line)use($annotated){if(!(error_reporting()&$severity) && !str_starts_with($message,'chmod():'))return false;throw new PhpErrorException(($annotated?'Application filesystem failure: ':'').$message,0,$severity,$file,$line);});
    }
    public function testFinderCanCacheWhenTheTransportDeclinesPermissionChanges(): void
    {
        Config::set('cache_dir','coveragepermissions://'.FUEL_TEST_TMP.'finder-permissions/');$finder=CoverageFinderCache::forge();$finder->read_cache('absent');$this->errors();
        // The directory permission exception is tolerated; native exclusive file
        // locking then rejects custom schemes, which the cache reports as false.
        try{self::assertFalse($finder->cache_entry('entry',['actual'=>'data']));}
        finally{restore_error_handler();}
        self::assertDirectoryExists(FUEL_TEST_TMP.'finder-permissions/');
    }
    public function testFinderPropagatesUnexpectedDirectoryPermissionErrorsAndReportsFileErrors(): void
    {
        $native=FUEL_TEST_TMP.'finder-annotated/';Config::set('cache_dir','coveragepermissions://'.$native);$finder=CoverageFinderCache::forge();$finder->read_cache('absent');$this->errors(true);CoveragePermissionFilesystem::$annotated=true;
        try{
            try{$finder->cache_entry('entry',['actual'=>'data']);self::fail('Application error annotations must not be silently treated as chmod permission warnings');}
            catch(PhpErrorException $error){self::assertSame('', $error->getMessage());}
            self::assertFalse($finder->cache_entry('entry',['actual'=>'data']));
        }finally{restore_error_handler();}
    }
    public function testLogAcceptsUnsupportedChmodButRethrowsOtherFilesystemErrors(): void
    {
        class_exists('Log');Config::set('log_path','coveragepermissions://'.FUEL_TEST_TMP.'logs/');Config::set('log_file','permission-warning.log');$this->errors();
        try{Log::initialize();self::assertFileExists(FUEL_TEST_TMP.'logs/permission-warning.log');}finally{restore_error_handler();}
        Config::set('log_file','annotated-warning.log');$this->errors(true);CoveragePermissionFilesystem::$annotated=true;
        try{$this->expectException(PhpErrorException::class);Log::initialize();}finally{restore_error_handler();}
    }
    public function testNativeFilePermissionFailuresAreToleratedOrReportedByTheirErrorCategory(): void
    {
        self::assertFileExists('/dev/null','This filesystem integration uses the real POSIX null device.');
        $dir=FUEL_TEST_TMP.'native-cache-permissions/';mkdir($dir,0700);Config::set('cache_dir',$dir);$finder=CoverageFinderCache::forge();$finder->read_cache('absent');
        symlink('/dev/null',$dir.'entry.pathcache');$this->errors();
        try{self::assertNotFalse($finder->cache_entry('entry',['actual'=>'discarded safely']));}finally{restore_error_handler();}
        $this->errors(true);try{self::assertFalse($finder->cache_entry('entry',['actual'=>'discarded safely']));}finally{restore_error_handler();}
    }
}

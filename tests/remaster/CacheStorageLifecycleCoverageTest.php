<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CacheStorageLifecycleCoverageTest extends TestCase
{
    private string $root;
    protected function setUp(): void
    {
        $this->root=FUEL_TEST_TMP.'cache-storage-'.bin2hex(random_bytes(6)).DS;mkdir($this->root,0700,true);
        \Config::set('cache',array_merge(\Config::get('cache'),['driver'=>'file','file'=>['path'=>$this->root],'expiration'=>null]));
    }
    private function cache(string $id='item'): CacheStorageLifecycleFileProbe {return new CacheStorageLifecycleFileProbe($id,['driver'=>'file','file'=>['path'=>$this->root]]);}
    private function failure(callable $operation,string $message): void
    {
        try {$operation();self::fail('Storage failure was swallowed');}catch(\FuelException|\UnexpectedValueException|\BadMethodCallException $error){self::assertStringContainsString($message,$error->getMessage());}
    }
    public function testFacadeCallComputesOnlyOnceAndMissingDriverIsExplicit(): void
    {
        $calls=0; $callback=function($value)use(&$calls){$calls++;return $value*2;};
        self::assertSame(12,\Cache::call('callback',$callback,[6]));self::assertSame(12,\Cache::call('callback',$callback,[9]));self::assertSame(1,$calls);
        \Config::set('cache.driver',null);$this->failure(fn()=>\Cache::forge('item'),'No cache driver');
    }
    public function testMagicMetadataHandlerSelectionAndPropertyValidation(): void
    {
        $cache=$this->cache();self::assertSame($cache,$cache->set_identifier('renamed'));self::assertSame('renamed',$cache->get_identifier());
        self::assertSame($cache,$cache->set_expiration());self::assertNull($cache->get_expiration());
        foreach (['get_unknown'=>"can't be read",'set_created'=>"can't be set",'illegal'=>'Illegal method'] as $method=>$message)$this->failure(fn()=>$cache->$method(),$message);
        $cache->set_contents(['value'=>1]);self::assertInstanceOf(\Cache_Handler_Serialized::class,$cache->get_content_handler());self::assertSame(['value'=>1],$cache->get_contents());
        $cache->reset();self::assertInstanceOf(\Cache_Handler_Json::class,$cache->get_content_handler('json'));
        $props=['created'=>time(),'expiration'=>null,'dependencies'=>[],'content_handler'=>'string'];
        foreach ([[],array_replace($props,['created'=>'invalid']),array_replace($props,['dependencies'=>[5]]),array_replace($props,['version'=>'bad']),array_replace($props,['dependency_versions'=>'bad'])] as $invalid)$this->failure(fn()=>$cache->loadProperties($invalid),'Cache');
        foreach ([false,[],42] as $payload)$this->failure(fn()=>$cache->decode($payload),'bad formatting');
        $this->failure(fn()=>$cache->decode('{{Fuel_Cache_Properties}}null{{/Fuel_Cache_Properties}}'),'properties retrieval');
        self::assertSame('fuel',$cache->validate('cache_id',false));self::assertSame('custom',$cache->validate('other','custom'));
        $cache->set_contents('value')->set();$cache->expireWithoutDriverOverride();self::assertFileDoesNotExist($this->root.'renamed.cache');
    }
    public static function writeFailures(): iterable
    {
        yield ['fopen:xb','open a temporary'];yield ['fwrite','write the complete'];yield ['fflush','flush or set permissions'];yield ['chmod','flush or set permissions'];yield ['rename','publish the cache'];
    }
    #[DataProvider('writeFailures')]
    public function testAtomicWriteFailuresPreserveOldValueAndRemoveTemporaryFiles(string $fault,string $message): void
    {
        require __DIR__.'/fixtures/cache-storage-lifecycle-filesystem.php';$cache=$this->cache();$cache->set('original');
        $GLOBALS['cache_storage_lifecycle_fault']=['operation'=>$fault,'root'=>$this->root];
        try {$this->failure(fn()=>$cache->set('replacement'),$message);}finally{unset($GLOBALS['cache_storage_lifecycle_fault']);}
        self::assertSame('original',$this->cache()->get());self::assertSame([] ,glob($this->root.'*.tmp'));
    }
    public static function readFailures(): iterable {yield ['flock:'.LOCK_SH,'lock the cache'];yield ['stream_get_contents','read the complete'];}
    #[DataProvider('readFailures')]
    public function testReadFailuresAreErrorsAndNeverMisses(string $fault,string $message): void
    {
        require __DIR__.'/fixtures/cache-storage-lifecycle-filesystem.php';$this->cache()->set('original');
        $GLOBALS['cache_storage_lifecycle_fault']=['operation'=>$fault,'root'=>$this->root];
        try{$this->failure(fn()=>$this->cache()->get(),$message);}finally{unset($GLOBALS['cache_storage_lifecycle_fault']);}
        self::assertSame('original',$this->cache()->get());
    }
    public static function expiryFailures(): iterable {yield ['flock:'.LOCK_EX,'lock an expired'];yield ['stream_get_contents','read an expired'];yield ['ftruncate','retire an expired'];yield ['fopen:r+b','open an expired'];}
    #[DataProvider('expiryFailures')]
    public function testExpiryCleanupFailureKeepsStoredPayload(string $fault,string $message): void
    {
        require __DIR__.'/fixtures/cache-storage-lifecycle-filesystem.php';$cache=$this->cache();$cache->set('original');$cache->readForExpiry();
        $GLOBALS['cache_storage_lifecycle_fault']=['operation'=>$fault,'root'=>$this->root];
        try{$this->failure(fn()=>$cache->expire(),$message);}finally{unset($GLOBALS['cache_storage_lifecycle_fault']);}
        self::assertSame('original',$this->cache()->get());
    }
    public function testDependencyReadAndFingerprintFailuresAreExplicit(): void
    {
        require __DIR__.'/fixtures/cache-storage-lifecycle-filesystem.php';$cwd=getcwd();chdir($this->root);file_put_contents('source','content');
        try {
            foreach (['fopen:rb'=>'read a file cache dependency','fstat'=>'fingerprint','hash_update_stream'=>'fingerprint'] as $fault=>$message) {
                // The dependency is relative for the legacy API; use its actual stream path.
                $GLOBALS['cache_storage_lifecycle_fault']=['operation'=>$fault,'root'=>'source'];
                $this->failure(fn()=>$this->cache()->dependency('source'),$message);
                unset($GLOBALS['cache_storage_lifecycle_fault']);
            }
        } finally {unset($GLOBALS['cache_storage_lifecycle_fault']);chdir($cwd);}
    }
    public function testComplexIdentifiersExpirationNormalizationAndStoredExpiry(): void
    {
        $id=['component'=>'value'];self::assertSame('_hashes.'.md5(serialize($id)),\Cache_Storage_Driver::stringify_identifier($id));
        $cache=$this->cache();$cache->set('fractional',0.25);self::assertSame('fractional',$cache->get());
        try {$cache->set('overflow',(string)PHP_INT_MAX);self::fail('Overflow accepted');}catch(\InvalidArgumentException $e){self::assertStringContainsString('timestamp range',$e->getMessage());}
        $path=$this->root.'item.cache';$payload=file_get_contents($path);$start='{{Fuel_Cache_Properties}}';$end='{{/Fuel_Cache_Properties}}';$offset=strpos($payload,$end);$props=json_decode(substr($payload,strlen($start),$offset-strlen($start)),true);$props['expiration']=time()-1;
        file_put_contents($path,$start.json_encode($props).$end.substr($payload,$offset+strlen($end)));
        self::assertSame('fractional',$cache->get(false));
        try {$cache->get();self::fail('Expired data accepted');}catch(\CacheExpiredException $e){self::assertSame('expired',$e->getMessage());}
        self::assertSame('',file_get_contents($path));
    }
    public function testSectionPurgePropagatesFailedDeletionWithoutRemovingOtherEntries(): void
    {
        require __DIR__.'/fixtures/cache-storage-lifecycle-filesystem.php';
        $this->cache('section.deep.item')->set('original');
        $GLOBALS['cache_storage_lifecycle_fault']=['operation'=>'unlink','root'=>$this->root];
        try {self::assertFalse($this->cache()->delete_all(null));}
        finally {unset($GLOBALS['cache_storage_lifecycle_fault']);}
        self::assertSame('original',$this->cache('section.deep.item')->get());
    }
    public function testDirectoryAndCorruptPayloadBoundaries(): void
    {
        $this->failure(fn()=>new \Cache_Storage_File('bad',['file'=>['path'=>$this->root.'missing']]),'does not exist');
        $cache=$this->cache('nested.item');mkdir($this->root.'nested');file_put_contents($this->root.'nested/item.cache','corrupt');
        try {$cache->get();self::fail('Corrupt payload accepted');}catch(\CacheNotFoundException $e){self::assertSame('not found',$e->getMessage());}
        unlink($this->root.'nested/item.cache');rmdir($this->root.'nested');file_put_contents($this->root.'nested','obstruction');
        $this->failure(fn()=>$cache->set('new'),'create the cache directory');$this->failure(fn()=>$cache->delete(),'directory is unavailable');
        unlink($this->root.'nested');self::assertTrue($cache->delete_all('missing'));
        try {$this->cache('missing.deep.item')->get();self::fail('Missing nested value accepted');}catch(\CacheNotFoundException $e){self::assertSame('not found',$e->getMessage());}
        foreach (['section.item','section.deep.item','other.item'] as $id)$this->cache($id)->set($id);
        self::assertTrue($cache->delete_all('section'));self::assertDirectoryDoesNotExist($this->root.'section');self::assertSame('other.item',$this->cache('other.item')->get());
        \Config::set('file.chmod.folders','0700');\Config::set('file.chmod.files','0600');\Cache_Storage_File::_init();self::assertSame(0700,\Config::get('file.chmod.folders'));self::assertSame(0600,\Config::get('file.chmod.files'));
    }
}
final class CacheStorageLifecycleFileProbe extends \Cache_Storage_File
{
    public function loadProperties($props){return $this->_load_properties($props);}
    public function decode($payload){return $this->unprep_contents($payload);}
    public function validate($key,$value){return $this->_validate_config($key,$value);}
    public function readForExpiry(){return $this->_get();}
    public function expire(){return $this->_delete_expired();}
    public function expireWithoutDriverOverride(){(new \ReflectionMethod(\Cache_Storage_Driver::class,'_delete_expired'))->invoke($this);}
    public function dependency($id){return $this->_dependency_version($id);}
}

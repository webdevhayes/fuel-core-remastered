<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
require_once __DIR__.'/fixtures/lifecycle-service-environment.php';
use PHPUnit\Framework\Attributes\DataProvider;
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class CacheStorageLifecycleCoverageBackendsTest extends TestCase
{
    private mixed $client=null;
    private array $config=[];
    private function memcached(): CacheStorageLifecycleMemcachedProbe
    {
        require_once __DIR__.'/fixtures/cache-storage-lifecycle-backends.php';
        $server=LifecycleServiceEnvironment::memcached();$native=new \Memcached;$native->addServer($server['host'],$server['port']);
        $this->client=new CacheStorageLifecycleMemcachedBoundary($native);CacheStorageLifecycleMemcachedProbe::client($this->client);
        $this->config=['driver'=>'memcached','memcached'=>['cache_id'=>'storage-'.bin2hex(random_bytes(10))]];
        return new CacheStorageLifecycleMemcachedProbe('section.item',$this->config);
    }
    private function redis(): CacheStorageLifecycleRedisProbe
    {
        require_once __DIR__.'/fixtures/cache-storage-lifecycle-backends.php';
        $name='storage-'.bin2hex(random_bytes(6));\Config::load('db',true);\Config::set('db.redis.'.$name,LifecycleServiceEnvironment::redis());
        $native=\Redis_Db::forge($name);self::assertSame('PONG',$native->ping());$this->client=new CacheStorageLifecycleRedisBoundary($native);
        $this->config=['driver'=>'redis','redis'=>['cache_id'=>'storage-'.bin2hex(random_bytes(10)),'database'=>$name,'expiration'=>null]];
        $cache=new CacheStorageLifecycleRedisProbe('section.item',$this->config);$cache->client($this->client);return $cache;
    }
    protected function tearDown(): void
    {
        if($this->client instanceof CacheStorageLifecycleMemcachedBoundary)foreach(array_unique($this->client->written) as $key)$this->client->native->delete($key);
        if($this->client instanceof CacheStorageLifecycleRedisBoundary)foreach(array_keys($this->client->keys) as $key)$this->client->native->del($key);
    }
    private function failure(callable $operation,string $message): void
    {
        try{$operation();self::fail('Backend failure swallowed');}catch(\FuelException|\UnexpectedValueException $e){self::assertStringContainsString($message,$e->getMessage());}
    }
    public function testMemcachedConstructorUsesRealServerAndRejectsInvalidServers(): void
    {
        CacheStorageLifecycleMemcachedProbe::client(false);
        $config=['driver'=>'memcached','memcached'=>['cache_id'=>'constructor-'.bin2hex(random_bytes(6)),'servers'=>[LifecycleServiceEnvironment::memcached()]]];
        $cache=new CacheStorageLifecycleMemcachedProbe('item',$config);$cache->set('connected');self::assertSame('connected',$cache->get());$cache->delete();
        $native=(new \ReflectionProperty(\Cache_Storage_Memcached::class,'memcached'))->getValue();$native->delete($cache->generation(null));
        foreach ([[['host'=>false,'port'=>11211]],[['host'=>'host','port'=>1]]] as $servers){CacheStorageLifecycleMemcachedProbe::client(false);$config['memcached']['servers']=$servers;$this->failure(fn()=>new CacheStorageLifecycleMemcachedProbe('item',$config),'Invalid Memcached server');}
        CacheStorageLifecycleMemcachedProbe::client(false);$config['memcached']['servers']=[['host'=>'127.0.0.1','port'=>11212]];
        $this->failure(fn()=>new CacheStorageLifecycleMemcachedProbe('item',$config),'no connection possible');
    }
    public function testUnavailableExtensionIsExplicitAndConfigurationValidationPreservesDefaults(): void
    {
        require_once __DIR__.'/fixtures/cache-storage-lifecycle-backends.php';CacheStorageLifecycleMemcachedProbe::client(false);$GLOBALS['cache_storage_memcached_unavailable']=true;
        try{$this->failure(fn()=>new CacheStorageLifecycleMemcachedProbe('item',['driver'=>'memcached']),"doesn't have the Memcached extension");}finally{unset($GLOBALS['cache_storage_memcached_unavailable']);}
        $cache=$this->memcached();self::assertSame('fuel',$cache->validate('cache_id',false));self::assertNull($cache->validate('expiration','invalid'));
        self::assertSame('original',$cache->validate('other','original'));self::assertSame(0,$cache->validate('servers',[['host'=>'host','port'=>11211]])[0]['weight']);
        self::assertSame('127.0.0.1',$cache->validate('servers',null)['default']['host']);
        foreach ([false,'broken','{{Fuel_Cache_Properties}}null{{/Fuel_Cache_Properties}}'] as $payload)$this->failure(fn()=>$cache->decode($payload),'Cache');
    }
    public static function memcachedFailures(): iterable
    {
        yield ['set','write','on write'];yield ['get','read','on read'];yield ['delete','delete','on delete'];yield ['set','clear','on invalidation'];yield ['getMulti','read','on metadata read'];yield ['cas','expiry','on expiry cleanup'];
    }
    #[DataProvider('memcachedFailures')]
    public function testMemcachedExternalErrorsRemainExplicit(string $method,string $operation,string $message): void
    {
        $cache=$this->memcached();$cache->set('original');$cache->readForExpiry();
        $this->client->fail=[$method];$this->client->code=\Memcached::RES_FAILURE;
        try{$this->failure(fn()=>match($operation){'write'=>$cache->set('replacement'),'read'=>$cache->get(),'delete'=>$cache->delete(),'clear'=>$cache->delete_all(null),'expiry'=>$cache->expire()},$message);}
        finally{$this->client->fail=[];$this->client->code=null;}
        self::assertSame('original',$cache->get());
    }
    public function testMemcachedInvalidGenerationAndInitializationFailureNeverReturnData(): void
    {
        $cache=$this->memcached();$this->client->fail=['add'];$this->client->code=\Memcached::RES_FAILURE;
        $this->failure(fn()=>$cache->get(),'on metadata initialization');
        $this->client->code=\Memcached::RES_NOTSTORED;$this->failure(fn()=>$cache->get(),'unavailable or invalid');
        $this->client->fail=[];$this->client->code=null;
        $key=$cache->generation(null);$this->client->native->set($key,'corrupt');$this->client->written[]=$key;
        $this->failure(fn()=>$cache->get(),'unavailable or invalid');
    }
    public function testMemcachedCorruptStoredPayloadIsAMiss(): void
    {
        $cache=$this->memcached();$cache->set('original');$key=$cache->key();$this->client->native->set($key,'corrupt');
        try{$cache->get();self::fail('Malformed cached value accepted');}catch(\CacheNotFoundException $e){self::assertSame('not found',$e->getMessage());}
    }
    public function testRedisMalformedGenerationsAndServerResultsRemainExplicit(): void
    {
        $cache=$this->redis();$cache->set('original');
        foreach ([false,[],['bad','bad']] as $response){$this->client->fault='generations';$this->client->response=$response;$this->failure(fn()=>$cache->get(),$response===['bad','bad']?'generation is invalid':'generations are unavailable');}
        $this->client->fault='write';$this->client->response=false;$this->failure(fn()=>$cache->set('replacement'),'invalid cache write result');
        $this->client->fault='set';$this->failure(fn()=>$cache->delete_all(null),'failed to invalidate');
        $this->client->fault=null;self::assertSame('original',$cache->get());
        foreach ([false,'malformed','{{Fuel_Cache_Properties}}null{{/Fuel_Cache_Properties}}'] as $payload)$this->failure(fn()=>$cache->decode($payload),'Cache');
        $key=$cache->key();$this->client->native->set($key,'corrupt');
        try{$cache->get();self::fail('Corrupt payload accepted');}catch(\CacheNotFoundException $e){self::assertSame('not found',$e->getMessage());}
        self::assertStringStartsWith('fuel:v2:', $cache->key());
    }
}
final class CacheStorageLifecycleMemcachedProbe extends \Cache_Storage_Memcached
{
    public function key(){return $this->_get_key();}
    public static function client($client){static::$memcached=$client;}
    public function validate($key,$value){return $this->_validate_config($key,$value);}
    public function decode($payload){return $this->unprep_contents($payload);}
    public function generation($section){return $this->_generation_key($section);}
    public function readForExpiry(){return $this->_get();}
    public function expire(){return $this->_delete_expired();}
}
final class CacheStorageLifecycleRedisProbe extends \Cache_Storage_Redis
{
    public function client($client){$this->connection=$client;}
    public function decode($payload){return $this->unprep_contents($payload);}
    public function key(){return $this->_get_key();}
}

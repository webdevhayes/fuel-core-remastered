<?php
namespace Fuel\Core;
function class_exists($class,$autoload=true){if($class==='Memcached' && !empty($GLOBALS['cache_storage_memcached_unavailable']))return false;return \class_exists($class,$autoload);}
namespace Fuel\Core\Tests\Remaster;
final class CacheStorageLifecycleMemcachedBoundary
{
    public array $written=[];
    public array $fail=[];
    public array $replace=[];
    public ?int $code=null;
    private bool $failed=false;
    public function __construct(public \Memcached $native){}
    public function __call($method,$args){
        if($method==='getResultCode')return $this->failed ? ($this->code??\Memcached::RES_FAILURE) : $this->native->getResultCode();
        if(array_key_exists($method,$this->replace))return $this->replace[$method];
        if(in_array($method,$this->fail,true)){$this->failed=true;return false;}
        $this->failed=false;
        $result=$this->native->$method(...$args);
        if(in_array($method,['set','add','cas'],true) && $result===true)$this->written[]=$args[$method==='cas'?1:0];
        return $result;
    }
}
final class CacheStorageLifecycleRedisBoundary
{
    public array $keys=[];
    public mixed $response=null;
    public ?string $fault=null;
    public function __construct(public \Redis_Db $native){}
    public function __call($method,$args){
        if($method==='eval') {
            foreach(array_slice($args,2,(int)$args[1]) as $key)$this->keys[$key]=true;
            $kind=str_contains($args[0],'local values = {}')?'generations':(str_contains($args[0],"'EXAT'")?'write':'read');
            if($this->fault===$kind)return $this->response;
        }
        if($method==='set'){$this->keys[$args[0]]=true;if($this->fault==='set')return false;}
        return $this->native->$method(...$args);
    }
}

<?php
class Mongo {}
class MongoConnectionException extends RuntimeException {}
class MongoCursorException extends RuntimeException {}
class MongoRegex { public function __construct(public string $regex) {} }
class MongoClient
{
    public static array $clients=[];
    public static bool $fail=false;
    public array $databases=[];
    public function __construct(public string $connectionString,public array $options)
    {
        if(self::$fail) { throw new MongoConnectionException('Connection refused',13); }
        self::$clients[]=$this;
    }
    public function __get($database) { return $this->databases[$database]??=$this->createDatabase($database); }
    private function createDatabase($name) { return new MongoLifecycleDatabase($name); }
}
class MongoLifecycleDatabase
{
    public array $collections=[];
    public array $commands=[];
    public bool $failDrop=false;
    public bool $failCommand=false;
    public function __construct(public string $name) {}
    public function __toString(): string { return $this->name; }
    public function __get($name) { return $this->collections[$name]??=new MongoLifecycleCollection($name); }
    public function drop() { if($this->failDrop) { throw new RuntimeException('Drop refused',17); } return true; }
    public function listCollections($system=false) { return array_values($this->collections); }
    public function command($query) { $this->commands[]=$query; if($this->failCommand) { throw new MongoCursorException('Command refused',19); } return ['ok'=>1,'query'=>$query]; }
}
class MongoLifecycleCursor implements IteratorAggregate
{
    public array $options=[];
    public function __construct(public array $documents) {}
    public function limit($limit) { $this->options['limit']=$limit; return $this; }
    public function skip($offset) { $this->options['skip']=$offset; return $this; }
    public function sort($sort) { $this->options['sort']=$sort; return $this; }
    public function count($foundOnly=false) { $this->options['foundOnly']=$foundOnly; return $foundOnly ? count(array_slice($this->documents,$this->options['skip']??0,$this->options['limit']??null)) : count($this->documents); }
    public function getIterator(): Traversable { return new ArrayIterator($this->documents); }
}
class MongoLifecycleCollection
{
    public array $documents=[['_id'=>1,'name'=>'Ada'],['_id'=>2,'name'=>'Grace']];
    public array $calls=[];
    public bool $assignId=true;
    public bool $indexResult=true;
    public ?string $fail=null;
    public ?MongoLifecycleCursor $cursor=null;
    public function __construct(public string $name) {}
    private function record($method,$arguments): void { $this->calls[]=[$method,$arguments]; if($this->fail===$method) { throw new MongoCursorException($method.' refused',23); } }
    public function find($where=[],$select=[]) { $this->record(__FUNCTION__,[$where,$select]); return $this->cursor=new MongoLifecycleCursor($this->documents); }
    public function findOne($where,$select) { $this->record(__FUNCTION__,[$where,$select]); return $this->documents[0]??null; }
    public function insert(&$data,$options) { $this->record(__FUNCTION__,[$data,$options]); if($this->assignId) { $data['_id']=91; } return true; }
    public function update($where,$data,$options) { $this->record(__FUNCTION__,[$where,$data,$options]); return true; }
    public function remove($where,$options) { $this->record(__FUNCTION__,[$where,$options]); return true; }
    public function drop() { $this->record(__FUNCTION__,[]); return true; }
    public function ensureIndex($keys,$options) { $this->record(__FUNCTION__,[$keys,$options]); return $this->indexResult; }
    public function deleteIndex($keys) { $this->record(__FUNCTION__,[$keys]); return $this->indexResult; }
    public function deleteIndexes() { $this->record(__FUNCTION__,[]); return true; }
    public function getIndexInfo() { return [['name'=>'name_1','key'=>['name'=>1]]]; }
    public function getName() { return $this->name; }
}

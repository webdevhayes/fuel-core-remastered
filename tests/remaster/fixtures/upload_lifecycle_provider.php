<?php
namespace FuelUploadLifecycle;
final class Error
{
    public function __construct(private int $code,private string $message) {}
    public function getError() { return $this->code; }
    public function getMessage() { return $this->message; }
}
final class File implements \IteratorAggregate
{
    public array $config=[];
    public int $validations=0;
    public int $saves=0;
    public function __construct(public array $data,public bool $valid=true,public array $errors=[]) {}
    public function getIterator(): \Traversable { return new \ArrayIterator($this->data); }
    public function isValid() { return $this->valid; }
    public function getErrors() { return $this->errors; }
    public function setConfig($key,$value=null) { $this->config=is_array($key)?array_merge($this->config,$key):array_merge($this->config,[$key=>$value]); }
    public function validate() { ++$this->validations; }
    public function save()
    {
        ++$this->saves;
        if(isset($this->config['moveCallback'])) {
            if(!is_callable($this->config['moveCallback'])) { throw new \RuntimeException('Configured move callback is not callable.'); }
            return call_user_func($this->config['moveCallback'],$this->data['tmp_name'],$this->data['path'].$this->data['filename']);
        }
        return true;
    }
}
class Provider
{
    public static array $files=[];
    public array $events=[];
    public int $processCalls=0;
    public function __construct(public array $config) {}
    public function processFiles() { ++$this->processCalls; }
    private function select($valid,$index) {
        $files=array_values(array_filter(self::$files,static fn($file)=>$file->isValid()===$valid));
        if($index===null) { return $files; }
        if(is_int($index)) { return isset($files[$index])?[$files[$index]]:[]; }
        return array_values(array_filter($files,static fn($file)=>$file->data['element']===$index));
    }
    public function getValidFiles($index=null) { return $this->select(true,$index); }
    public function getInvalidFiles($index=null) { return $this->select(false,$index); }
    public function getAllFiles() { return self::$files; }
    public function register($event,$callback) { $this->events[$event]=$callback; }
    public function setConfig($key,$value) { $this->config[$key]=$value; foreach(self::$files as $file) { $file->setConfig($key,$value); } }
}

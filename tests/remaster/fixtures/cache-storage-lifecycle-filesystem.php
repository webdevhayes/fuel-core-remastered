<?php
namespace Fuel\Core;
function cache_storage_lifecycle_fault($operation,$subject){
    $fault=$GLOBALS['cache_storage_lifecycle_fault']??[];
    if (($fault['operation']??null)!==$operation) return false;
    $path=is_resource($subject)?(stream_get_meta_data($subject)['uri']??''):$subject;
    return is_string($path) && str_starts_with($path,$fault['root']);
}
function fopen($filename,$mode,...$args){return cache_storage_lifecycle_fault('fopen:'.$mode,$filename)?false:\fopen($filename,$mode,...$args);}
function fstat($stream){return cache_storage_lifecycle_fault('fstat',$stream)?false:\fstat($stream);}
function hash_update_stream($context,$stream,$length=-1){return cache_storage_lifecycle_fault('hash_update_stream',$stream)?false:\hash_update_stream($context,$stream,$length);}
function flock($stream,$operation,&$would_block=null){return cache_storage_lifecycle_fault('flock:'.$operation,$stream)?false:\flock($stream,$operation,$would_block);}
function stream_get_contents($stream,...$args){return cache_storage_lifecycle_fault('stream_get_contents',$stream)?false:\stream_get_contents($stream,...$args);}
function fwrite($stream,$data,...$args){return cache_storage_lifecycle_fault('fwrite',$stream)?0:\fwrite($stream,$data,...$args);}
function fflush($stream){return cache_storage_lifecycle_fault('fflush',$stream)?false:\fflush($stream);}
function ftruncate($stream,$size){return cache_storage_lifecycle_fault('ftruncate',$stream)?false:\ftruncate($stream,$size);}
function chmod($filename,$permissions){return cache_storage_lifecycle_fault('chmod',$filename)?false:\chmod($filename,$permissions);}
function rename($from,$to,...$args){return cache_storage_lifecycle_fault('rename',$from)?false:\rename($from,$to,...$args);}
function unlink($filename,...$args){return cache_storage_lifecycle_fault('unlink',$filename)?false:\unlink($filename,...$args);}

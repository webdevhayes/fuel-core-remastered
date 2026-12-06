<?php
namespace Fuel\Core;

final class FtpLifecycleBoundary
{
    public static array $calls=[];
    public static array $fail=[];
    public static array $directories=['/'=>true];
    public static array $files=[];
    public static array $lists=[];
    public static function call(string $name,array $arguments,$default=true)
    {
        $parts=explode('\\',$name); $name=end($parts);
        self::$calls[]=[$name,$arguments];
        return in_array($name,self::$fail,true) ? false : $default;
    }
}
function ftp_connect($host,$port,$timeout) { return FtpLifecycleBoundary::call(__FUNCTION__,[$host,$port,$timeout],fopen('php://temp','w+')); }
function ftp_ssl_connect($host,$port,$timeout) { return FtpLifecycleBoundary::call(__FUNCTION__,[$host,$port,$timeout],fopen('php://temp','w+')); }
function ftp_login($connection,$user,$password) { return FtpLifecycleBoundary::call(__FUNCTION__,[$user,$password]); }
function ftp_pasv($connection,$passive) { return FtpLifecycleBoundary::call(__FUNCTION__,[$passive]); }
function ftp_chdir($connection,$path) { return FtpLifecycleBoundary::call(__FUNCTION__,[$path],isset(FtpLifecycleBoundary::$directories[$path])); }
function ftp_mkdir($connection,$path) { $result=FtpLifecycleBoundary::call(__FUNCTION__,[$path],$path); if($result!==false) { FtpLifecycleBoundary::$directories[$path]=true; } return $result; }
function ftp_put($connection,$remote,$local,$mode) { $result=FtpLifecycleBoundary::call(__FUNCTION__,[$remote,$local,$mode]); if($result) { FtpLifecycleBoundary::$files[$remote]=file_get_contents($local); } return $result; }
function ftp_get($connection,$local,$remote,$mode) { $result=FtpLifecycleBoundary::call(__FUNCTION__,[$local,$remote,$mode],isset(FtpLifecycleBoundary::$files[$remote])); if($result) { file_put_contents($local,FtpLifecycleBoundary::$files[$remote]); } return $result; }
function ftp_rename($connection,$old,$new) { $result=FtpLifecycleBoundary::call(__FUNCTION__,[$old,$new]); if($result&&isset(FtpLifecycleBoundary::$files[$old])) { FtpLifecycleBoundary::$files[$new]=FtpLifecycleBoundary::$files[$old]; unset(FtpLifecycleBoundary::$files[$old]); } return $result; }
function ftp_delete($connection,$path) { $result=FtpLifecycleBoundary::call(__FUNCTION__,[$path],!isset(FtpLifecycleBoundary::$directories[$path])); if($result) { unset(FtpLifecycleBoundary::$files[$path]); } return $result; }
function ftp_rmdir($connection,$path) { $result=FtpLifecycleBoundary::call(__FUNCTION__,[$path]); if($result) { unset(FtpLifecycleBoundary::$directories[$path]); } return $result; }
function ftp_chmod($connection,$permissions,$path) { return FtpLifecycleBoundary::call(__FUNCTION__,[$permissions,$path],$permissions); }
function ftp_nlist($connection,$path) { return FtpLifecycleBoundary::call(__FUNCTION__,[$path],FtpLifecycleBoundary::$lists[$path]??[]); }
function ftp_close($connection) { return FtpLifecycleBoundary::call(__FUNCTION__,[]); }

<?php
namespace Fuel\Core;
final class CliLifecycleBoundary
{
    public static array $input=[];
    public static array $calls=[];
    public static bool $windows=false;
}
function readline($prefix='') { CliLifecycleBoundary::$calls[]=['readline',$prefix]; return array_shift(CliLifecycleBoundary::$input); }
function fgets($stream,$length=null) { if($stream===STDIN) { CliLifecycleBoundary::$calls[]=['stdin']; return array_shift(CliLifecycleBoundary::$input); } return $length===null?\fgets($stream):\fgets($stream,$length); }
function sleep($seconds) { CliLifecycleBoundary::$calls[]=['sleep',$seconds]; return 0; }
function is_windows() { return CliLifecycleBoundary::$windows; }
function popen($command,$mode) { CliLifecycleBoundary::$calls[]=['popen',$command,$mode]; return fopen('php://temp','w+'); }
function pclose($stream) { fclose($stream); return 0; }

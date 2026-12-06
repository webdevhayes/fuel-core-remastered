<?php
namespace Fuel\Core;

final class FileCoverageNativeBoundary
{
    public static array $handlers = [];
}
function mkdir($path, $permissions = 0777, $recursive = false, $context = null) {
    if (isset(FileCoverageNativeBoundary::$handlers[__FUNCTION__])) { return (FileCoverageNativeBoundary::$handlers[__FUNCTION__])($path, $permissions, $recursive); }
    return \mkdir($path, $permissions, $recursive, $context);
}
function chmod($path, $permissions) {
    if (isset(FileCoverageNativeBoundary::$handlers[__FUNCTION__])) { return (FileCoverageNativeBoundary::$handlers[__FUNCTION__])($path, $permissions); }
    return \chmod($path, $permissions);
}
function rename($from, $to, $context = null) {
    if (isset(FileCoverageNativeBoundary::$handlers[__FUNCTION__])) { return (FileCoverageNativeBoundary::$handlers[__FUNCTION__])($from, $to); }
    return \rename($from, $to, $context);
}
function copy($from, $to, $context = null) {
    if (isset(FileCoverageNativeBoundary::$handlers[__FUNCTION__])) { return (FileCoverageNativeBoundary::$handlers[__FUNCTION__])($from, $to); }
    return \copy($from, $to, $context);
}
function unlink($path, $context = null) {
    if (isset(FileCoverageNativeBoundary::$handlers[__FUNCTION__])) { return (FileCoverageNativeBoundary::$handlers[__FUNCTION__])($path); }
    return \unlink($path, $context);
}
function flock($stream, $operation, &$wouldBlock = null) {
    if (isset(FileCoverageNativeBoundary::$handlers[__FUNCTION__])) { return (FileCoverageNativeBoundary::$handlers[__FUNCTION__])($stream, $operation); }
    return \flock($stream, $operation, $wouldBlock);
}
function microtime($asFloat = false) {
    if (isset(FileCoverageNativeBoundary::$handlers[__FUNCTION__])) { return (FileCoverageNativeBoundary::$handlers[__FUNCTION__])($asFloat); }
    return \microtime($asFloat);
}
function fopen($filename, $mode, $useIncludePath = false, $context = null) {
    if (isset(FileCoverageNativeBoundary::$handlers[__FUNCTION__])) { return (FileCoverageNativeBoundary::$handlers[__FUNCTION__])($filename, $mode); }
    return \fopen($filename, $mode, $useIncludePath, $context);
}

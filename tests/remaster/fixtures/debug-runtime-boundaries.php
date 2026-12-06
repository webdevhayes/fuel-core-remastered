<?php
namespace Fuel\Core;

function function_exists($name) { return $name === 'getrusage' ? false : \function_exists($name); }
function get_cfg_var($name) { return $name === 'cfg_file_path' ? '/missing-coverage-php.ini' : \get_cfg_var($name); }
function debug_backtrace($options = DEBUG_BACKTRACE_PROVIDE_OBJECT, $limit = 0) {
    $trace = \debug_backtrace($options, $limit);
    // The native provider contributes a frame inside Debug. Exercise its
    // supported conventional installed path while retaining real caller data.
    $trace[0]['file'] = '/fixture/fuel/core/classes/debug.php';
    return $trace;
}

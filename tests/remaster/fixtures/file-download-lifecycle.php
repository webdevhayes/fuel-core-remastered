<?php
if ($argv[5] === 'coverage') { xdebug_start_code_coverage(XDEBUG_CC_UNUSED); }
[$script, $core, $path, $report, $scenario] = $argv;
register_shutdown_function(static function () use ($report, $path, $scenario) {
    $result = [];
    try {
        if ($scenario === 'missing') { unlink($path); }
        Event::trigger('fuel-shutdown');
    } catch (Throwable $error) { $result['error'] = get_class($error).': '.$error->getMessage(); }
    $result['exists'] = is_file($path);
    file_put_contents($report.'.json', json_encode($result, JSON_THROW_ON_ERROR));
    if (function_exists('xdebug_code_coverage_started') && xdebug_code_coverage_started()) {
        file_put_contents($report.'.coverage', serialize(xdebug_get_code_coverage()));
    }
});
require $core.'tests/remaster/bootstrap.php';
ob_start(); echo 'discard this buffer';
File::download($path, 'download.txt', 'text/plain', null, $scenario === 'delete', $scenario === 'inline' ? 'inline' : 'invalid');

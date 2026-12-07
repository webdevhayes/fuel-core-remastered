<?php
// Capture the native handler registration boundary, preserving real Fuel data.
if (!function_exists('session_set_save_handler'))
{
    function session_set_save_handler(...$arguments): bool
    {
        $GLOBALS['nativeSessionCallbacks'] = $arguments;
        return true;
    }
}
error_reporting(E_ALL);
if ($argv[3] === 'coverage') { xdebug_start_code_coverage(XDEBUG_CC_UNUSED); }
require dirname(__DIR__).'/bootstrap.php';
$version = ['legacy' => 70300, 'typed84' => 80300, 'typed86' => 80400][$argv[1]];
define('Fuel\\Core\\PHP_VERSION_ID', $version);
Config::load('session', true);
Config::set('session.auto_initialize', false);
class_exists('Session');
$config = require COREPATH.'config/session.php';
$config['auto_initialize'] = true;
$config['native_emulation'] = true;
$config['driver'] = 'file';
$config['file'] = ['cookie_name' => 'native_coverage', 'path' => FUEL_TEST_TMP.'tmp', 'gc_probability' => 0];
$config['enable_cookie'] = false;
$config['encrypt_cookie'] = false;
Config::set('session', $config);
Session::_init();
Session::set(['keep' => 'before', 'remove' => 'removed']);
$callbacks = $GLOBALS['nativeSessionCallbacks'];
$object = $callbacks[0] instanceof SessionHandlerInterface;
$call = static function (string $name, int $index, ...$args) use ($callbacks, $object) {
    return $object ? $callbacks[0]->$name(...$args) : $callbacks[$index](...$args);
};
$opened = $call('open', 0, FUEL_TEST_TMP, 'native');
$read = $call('read', 2, 'session-id');
$_SESSION['keep'] = 'after';
unset($_SESSION['remove']);
$written = $call('write', 3, 'session-id', '');
$closed = $call('close', 1);
$hasSid = $object && method_exists($callbacks[0], 'create_sid');
$sid = $hasSid ? $callbacks[0]->create_sid() : Session::key();
$valid = !$object || ($hasSid && method_exists($callbacks[0], 'validateId')
    && $callbacks[0]->validateId($sid) && !$callbacks[0]->validateId('foreign-session-id'));
if ($object && method_exists($callbacks[0], 'validate_sid')) {
    $valid = $valid && $callbacks[0]->validate_sid($sid) && !$callbacks[0]->validate_sid('foreign-session-id');
}
$data = Session::get();
$collected = $call('gc', 5, 3600);
$destroyed = $call('destroy', 4, $sid);
$result = ['open' => $opened, 'read' => $read, 'write' => $written, 'close' => $closed,
    'data' => $data, 'valid_sid' => $valid, 'gc' => (bool) $collected, 'destroy' => $destroyed];
if ($argv[3] === 'coverage') {
    file_put_contents($argv[2], serialize(xdebug_get_code_coverage()));
    xdebug_stop_code_coverage();
}
echo json_encode($result, JSON_THROW_ON_ERROR);

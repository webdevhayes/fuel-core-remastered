<?php
// A real child runtime with selected optional native functions disabled.
error_reporting(E_ALL);
if ($argv[3] === 'coverage') {
    xdebug_start_code_coverage(XDEBUG_CC_UNUSED);
}
define('COREPATH', $argv[1]);
define('DS', DIRECTORY_SEPARATOR);
require COREPATH.'base.php';
$result = [
    'first_key' => array_key_first(['first' => 1, 'last' => 2]),
    'last_key' => array_key_last(['first' => 1, 'last' => 2]),
    'empty_first_key' => array_key_first([]),
    'empty_last_key' => array_key_last([]),
    'first' => array_first(['first' => 1, 'last' => 2]),
    'last' => array_last(['first' => 1, 'last' => 2]),
    'empty_first' => array_first([]),
    'empty_last' => array_last([]),
    'valid_json' => json_validate('{"answer":42}'),
    'invalid_json' => json_validate('{'),
    'nonstring_json' => json_validate([]),
    'hash' => hash_pbkdf2('sha256', 'password', 'salt', 2, 32),
    'raw_hash' => bin2hex(hash_pbkdf2('sha256', 'password', 'salt', 2, 32, true)),
];
if ($argv[3] === 'coverage') {
    file_put_contents($argv[2], serialize(xdebug_get_code_coverage()));
    xdebug_stop_code_coverage();
}
echo json_encode($result, JSON_THROW_ON_ERROR);

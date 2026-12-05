<?php
$checks = 0;
register_shutdown_function(function () use (&$checks) {
    if ($checks !== 10) {
        fwrite(STDERR, "Compatibility checks did not complete\n");
        exit(1);
    }
});
require dirname(__DIR__).'/bootstrap.php';
$check = function ($ok, $message) use (&$checks) {
    if (!$ok) { throw new RuntimeException($message); }
    ++$checks;
};
$check(Fuel::$initialized, 'Core initialization failed');
$check(Arr::remasterMarker() === 'application-override', 'Application override lost');
$check(Fuel\Core\Arr::get(['answer' => 42], 'answer') === 42, 'Namespaced core unavailable');
foreach (['auth', 'email', 'oil', 'orm', 'parser'] as $package) {
    Package::load($package);
    $check(Package::loaded($package), 'Package failed: '.$package);
}
$response = Request::forge('compatibility/index')->execute()->response();
$check($response->status === 200 && $response->body() === 'remaster-ok', 'Request dispatch failed');
try {
    Request::forge('missing/route')->execute();
    throw new RuntimeException('Missing route did not throw');
} catch (HttpNotFoundException $e) { ++$checks; }
echo "remaster-cli-ok: $checks checks\n";

<?php

// Run Fuel's shutdown output before the standalone fixture removes its paths.
register_shutdown_function(static function () { Fuel::finish(); });
require dirname(__DIR__).'/bootstrap.php';

Fuel::$is_cli = false;
Fuel::$env = Fuel::PRODUCTION;
Config::set('errors.problem_details', array('enabled' => true, 'allow_wildcards' => false));

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/ready') { echo 'ready'; return; }

set_exception_handler(array('Errorhandler', 'exception_handler'));
Profiler::init();
ob_start();

if ($path === '/fatal')
{
    echo '<p>buffered private HTML</p>';
    throw new RuntimeException('secret SQL credentials /private/file.php');
}
if ($path === '/http')
{
    echo '<p>buffered private HTML</p>';
    throw new HttpNotFoundException('secret resource metadata');
}
if ($path === '/legacy')
{
    Config::set('errors.problem_details.enabled', false);
    throw new HttpNotFoundException('legacy public message');
}
Http_Problem::response(422, array('detail' => 'Public validation message.'))->send(true);

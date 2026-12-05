<?php
require dirname(__DIR__).'/bootstrap.php';
try {
    $path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    $response = Request::forge($path ?: 'compatibility/index')->execute()->response();
} catch (HttpNotFoundException $e) {
    $response = Response::forge('not-found', 404);
}
$response->send(true);

<?php
/** Standalone check against an isolated Composer Monolog/psr-log installation. */

require dirname(__DIR__).'/bootstrap.php';

$autoload = $argv[1] ?? '';
if ( ! is_file($autoload)) throw new RuntimeException('Supply the isolated vendor/autoload.php path.');
// The normal bootstrap has not loaded Monolog or psr/log. Composer prepends this
// separate dependency loader, so the adapter must satisfy its actual interfaces.
require $autoload;
$loggerFile = (new ReflectionClass(Monolog\Logger::class))->getFileName();
if ( ! str_starts_with(realpath($loggerFile), realpath(dirname($autoload)).DIRECTORY_SEPARATOR))
{
	throw new RuntimeException('The requested isolated Monolog installation was not loaded.');
}

$checks = 0;
$check = static function ($condition, $message) use (&$checks) {
	if ( ! $condition) throw new RuntimeException($message);
	$checks++;
};

Config::set('log_threshold', Fuel::L_ALL);
$handler = new Monolog\Handler\TestHandler();
$backend = new Monolog\Logger('original', array($handler));
$logger = new Psr_Logger('compatibility', $backend);
$check($logger instanceof Psr\Log\LoggerInterface, 'PSR logger interface mismatch');
$error = new RuntimeException('synthetic context');
$logger->warning(new class { public function __toString(): string { return 'message {id}'; } }, array('id' => 5, 'exception' => $error));
$record = $handler->getRecords()[0];
$check($record['channel'] === 'compatibility', 'Channel was not preserved');
$check($backend->getName() === 'original', 'Original channel was mutated');
$check($record['context']['id'] === 5 && $record['context']['exception'] === $error, 'Context changed');
$check($record['level'] === 300 && $record['message'] === 'message {id}', 'Level or message changed');
Config::set('log_threshold', Fuel::L_ERROR);
$logger->debug('filtered');
$logger->error('recorded');
$check(count($handler->getRecords()) === 2, 'Fuel threshold was not applied');
try { $logger->log('invalid', 'message'); throw new RuntimeException('Unknown level accepted'); }
catch (Psr\Log\InvalidArgumentException $expected) { $checks++; }
Config::set('log_threshold', Fuel::L_ALL);
foreach (array('debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency') as $level)
{
	$logger->$level('forwarded');
}
$check(count($handler->getRecords()) === 10, 'AbstractLogger level forwarding failed');
$check( ! class_exists('Fuel\\Core\\Log', false), 'Injected logger initialized the default sink');
echo json_encode(array('php' => PHP_VERSION, 'checks' => $checks,
	'monolog_file' => $loggerFile,
	'psr_interface_file' => (new ReflectionClass(Psr\Log\LoggerInterface::class))->getFileName()), JSON_PRETTY_PRINT).PHP_EOL;

<?php
/**
 * Run synthetic companion feature checks against local remastered checkouts.
 * Requires a dedicated MySQL/MariaDB test database in FUEL_TEST_MYSQL_DSN,
 * FUEL_TEST_MYSQL_USER and FUEL_TEST_MYSQL_PASSWORD. Only uniquely named
 * fixture tables are created and removed; application source is never edited.
 *
 * php tools/verify-companions.php --forks=/parent/of/companion/checkouts
 *     [--php=/path/to/php] [--composer=/path/to/composer.phar]
 *     [--dependencies=/path/to/test-dependency-directory] [--group=orm]
 *
 * The optional dependencies directory must contain vendor/autoload.php and
 * the dependencies declared in tests/companions/composer.json. Otherwise an
 * isolated Composer install is made. Logs and the synthetic app are retained.
 * @license MIT
 */
if (PHP_SAPI !== 'cli')
{
	throw new RuntimeException('Run this verifier with PHP CLI.');
}
error_reporting(E_ALL);
set_error_handler(static function ($severity, $message, $file, $line) {
	if (error_reporting() & $severity)
	{
		throw new ErrorException($message, 0, $severity, $file, $line);
	}
	return false;
});

$options = getopt('', array('php:', 'composer:', 'forks:', 'dependencies:', 'group:'));
$core = dirname(__DIR__);
$php = $options['php'] ?? PHP_BINARY;
$composer = $options['composer'] ?? 'composer';
$forks = realpath($options['forks'] ?? dirname($core));
$groups = array('orm', 'simpleauth', 'ormauth', 'email', 'parser', 'oil');
if (isset($options['group']))
{
	if ( ! in_array($options['group'], $groups, true))
	{
		throw new InvalidArgumentException('Unknown companion feature group.');
	}
	$groups = array($options['group']);
}
$run = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fuel-companions-'.bin2hex(random_bytes(10));
mkdir($run, 0700, true);

function companion_command(array $command, string $cwd, string $log, ?array $environment = null): string
{
	$process = proc_open($command, array(0 => array('pipe', 'r'), 1 => array('file', $log, 'wb'), 2 => array('redirect', 1)), $pipes, $cwd, $environment);
	if ( ! is_resource($process))
	{
		throw new RuntimeException('Unable to launch companion check.');
	}
	fclose($pipes[0]);
	$status = proc_close($process);
	$output = file_get_contents($log);
	if ($status !== 0)
	{
		throw new RuntimeException('Companion check failed ('.$status.'): '.$log."\n".$output);
	}
	return $output;
}

try
{
	foreach (array('auth', 'orm', 'email', 'parser', 'oil') as $package)
	{
		$manifest = $forks.'/fuel-'.$package.'-remastered/composer.json';
		if ( ! is_file($manifest) or json_decode(file_get_contents($manifest), true, 512, JSON_THROW_ON_ERROR)['name'] !== 'webdevhayes/fuel-'.$package.'-remastered')
		{
			throw new RuntimeException('Missing remastered companion checkout: '.$package);
		}
	}
	if (array_intersect($groups, array('orm', 'simpleauth', 'ormauth', 'oil')) and ! str_starts_with(getenv('FUEL_TEST_MYSQL_DSN') ?: '', 'mysql:'))
	{
		throw new RuntimeException('Set FUEL_TEST_MYSQL_DSN to a dedicated MySQL/MariaDB test database.');
	}
	$dependencies = isset($options['dependencies']) ? realpath($options['dependencies']) : $run.'/dependencies';
	if (in_array('parser', $groups, true))
	{
		if ( ! isset($options['dependencies']))
		{
			mkdir($dependencies, 0700);
			copy($core.'/tests/companions/composer.json', $dependencies.'/composer.json');
			is_file($core.'/tests/companions/composer.lock') and copy($core.'/tests/companions/composer.lock', $dependencies.'/composer.lock');
			$command = str_ends_with($composer, '.phar') ? array($php, $composer) : array($composer);
			companion_command(array_merge($command, array('install', '--no-interaction', '--no-scripts', '--no-plugins', '--no-progress', '--prefer-dist')), $dependencies, $run.'/dependencies.log');
		}
		if ( ! is_file($dependencies.'/vendor/autoload.php'))
		{
			throw new RuntimeException('Missing test-only Twig dependencies.');
		}
	}
	$environment = getenv();
	$environment['FUEL_COMPANION_FORKS'] = $forks;
	$environment['FUEL_COMPANION_DEPS'] = $dependencies;
	$results = array();
	foreach ($groups as $group)
	{
		$environment['FUEL_COMPANION_APP'] = $run.'/'.$group;
		$environment['FUEL_COMPANION_PREFIX'] = 'fc_'.bin2hex(random_bytes(6)).'_';
		$environment['FUEL_COMPANION_GROUP'] = $group;
		$output = companion_command(array($php, '-d', 'error_reporting=-1', '-d', 'display_errors=1', $core.'/tests/companions/'.$group.'.php'), $run, $run.'/'.$group.'.log', $environment);
		$result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
		if (($result['group'] ?? null) !== $group or ($result['checks'] ?? 0) < 1)
		{
			throw new RuntimeException('Invalid acceptance result for '.$group.': '.$output);
		}
		$results[] = $result;
		echo $group.': '.$result['checks'].' checks passed on PHP '.$result['php']."\n";
	}
	file_put_contents($run.'/results.json', json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
	echo 'Evidence: '.$run."\n";
}
catch (Throwable $exception)
{
	fwrite(STDERR, $exception->getMessage()."\nEvidence: ".$run."\n");
	exit(1);
}

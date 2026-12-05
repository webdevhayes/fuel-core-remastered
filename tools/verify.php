<?php
/**
 * Install the public legacy-app fixture into a disposable Composer consumer.
 *
 * Usage: php tools/verify.php [--php=/path/to/php] [--composer=/path/to/composer.phar]
 *                            [--forks=/parent/of/the/five/companion/checkouts]
 *
 * Requires PHP CLI 8.4, 8.5 or 8.6, Composer 2, and companion checkouts using the remastered
 * package identities. Application files and source repositories are not edited.
 * The temporary consumer and its logs are retained as verification evidence.
 *
 * @license MIT
 */

if (PHP_SAPI !== 'cli')
{
	fwrite(STDERR, "Run this verifier with PHP CLI.\n");
	exit(1);
}

$options = getopt('', array('php:', 'composer:', 'forks:'));
$core = dirname(__DIR__);
$php = $options['php'] ?? PHP_BINARY;
$composer = $options['composer'] ?? 'composer';
$php = is_file($php) ? realpath($php) : $php;
$composer = is_file($composer) ? realpath($composer) : $composer;
$forks = $options['forks'] ?? dirname($core);
$run = rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'fuel-remaster-check-'.bin2hex(random_bytes(12));
$server = null;

/** Run without a shell, preserving stdout/stderr and checking the exit status. */
function remaster_run(array $command, string $directory, string $log, ?array $environment = null, bool $mustSucceed = true): array
{
	$process = proc_open($command, array(
		0 => array('pipe', 'r'),
		1 => array('file', $log, 'wb'),
		2 => array('redirect', 1),
	), $pipes, $directory, $environment);
	if ( ! is_resource($process))
	{
		throw new RuntimeException('Could not start verification command.');
	}
	fclose($pipes[0]);
	$status = proc_close($process);
	$output = file_get_contents($log);
	if ($mustSucceed and $status !== 0)
	{
		throw new RuntimeException('Command failed ('.$status.'). See '.$log."\n".$output);
	}
	return array($status, $output);
}

/** Fetch a local HTTP response, including non-2xx responses, with a deadline. */
function remaster_http(string $url): ?array
{
	$context = stream_context_create(array('http' => array('ignore_errors' => true, 'timeout' => 2)));
	$stream = @fopen($url, 'rb', false, $context);
	if ($stream === false)
	{
		return null;
	}
	try
	{
		$body = stream_get_contents($stream);
		$metadata = stream_get_meta_data($stream);
		$status = 0;
		foreach ($metadata['wrapper_data'] ?? array() as $header)
		{
			if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', $header, $match))
			{
				$status = (int) $match[1];
			}
		}
		return array($status, $body);
	}
	finally
	{
		fclose($stream);
	}
}

try
{
	$fixture = $core.'/tests/fixtures/legacy-app';
	if ( ! is_file($fixture.'/bootstrap.php'))
	{
		throw new RuntimeException('The public legacy-app fixture is missing.');
	}
	if ( ! mkdir($run, 0700, true))
	{
		throw new RuntimeException('Could not create a temporary consumer.');
	}
	mkdir($run.'/verification-logs', 0700);
	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::SELF_FIRST
	);
	foreach ($files as $file)
	{
		$destination = $run.'/'.substr($file->getPathname(), strlen($fixture) + 1);
		$copied = $file->isDir() ? mkdir($destination, 0700, true) : copy($file->getPathname(), $destination);
		if ( ! $copied)
		{
			throw new RuntimeException('Could not copy the synthetic application fixture.');
		}
	}
	$manifest = array(
		'name' => 'webdevhayes/remaster-compatibility-fixture',
		'description' => 'Synthetic compatibility checks',
		'license' => 'MIT',
		'require' => array('php' => '~8.4.0 || ~8.5.0 || ~8.6.0', 'fuelphp/upload' => '^2.0.10'),
		'repositories' => array(),
		'config' => array('vendor-dir' => 'fuel/vendor', 'allow-plugins' => array('composer/installers' => true)),
		'extra' => array('installer-paths' => array()),
		'prefer-stable' => true,
	);
	$sources = array();
	foreach (array('core', 'auth', 'email', 'oil', 'orm', 'parser') as $package)
	{
		$name = 'webdevhayes/fuel-'.$package.'-remastered';
		$source = realpath($package === 'core' ? $core : $forks.'/fuel-'.$package.'-remastered');
		if ($source === false or ! is_file($source.'/composer.json'))
		{
			throw new RuntimeException('Missing checkout for '.$name.'. See docs/remaster-testing.md.');
		}
		$packageManifest = json_decode(file_get_contents($source.'/composer.json'), true, 512, JSON_THROW_ON_ERROR);
		if (($packageManifest['name'] ?? null) !== $name)
		{
			throw new RuntimeException('Checkout '.$source.' does not use the remastered Composer identity. Check out codex/php84-packagist.');
		}
		$source = str_replace('\\', '/', $source);
		$sources[$name] = $source;
		$manifest['require'][$name] = 'dev-codex/php84-packagist';
		$manifest['repositories'][] = array(
			'type' => 'path', 'url' => $source,
			'options' => array('symlink' => false, 'versions' => array($name => 'dev-codex/php84-packagist')),
		);
		$path = $package === 'core' ? 'fuel/core/' : 'fuel/packages/'.$package.'/';
		$manifest['extra']['installer-paths'][$path] = array($name);
	}
	file_put_contents($run.'/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
	file_put_contents($run.'/verification-logs/sources.json', json_encode($sources, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
	$composerCommand = str_ends_with(strtolower($composer), '.phar') ? array($php, $composer) : array($composer);
	$commands = array(
		'update' => array('update', '--no-scripts', '--no-interaction', '--prefer-dist', '--no-progress'),
		'install' => array('install', '--no-scripts', '--no-interaction', '--prefer-dist', '--no-progress'),
		'validate' => array('validate', '--strict'),
		'audit' => array('audit', '--locked'),
		'platform' => array('check-platform-reqs'),
	);
	foreach ($commands as $label => $arguments)
	{
		echo 'Checking Composer '.$label."...\n";
		remaster_run(array_merge($composerCommand, $arguments), $run, $run.'/verification-logs/composer-'.$label.'.log');
	}
	foreach (array('core', 'auth', 'email', 'oil', 'orm', 'parser') as $package)
	{
		$path = $package === 'core' ? 'fuel/core/bootstrap.php' : 'fuel/packages/'.$package.'/bootstrap.php';
		if ( ! is_file($run.'/'.$path))
		{
			throw new RuntimeException('Missing installed package bootstrap: '.$path);
		}
	}
	if (is_dir($run.'/fuel/packages/fuel-core-remastered'))
	{
		throw new RuntimeException('A second core runtime was installed.');
	}
	$fixtureEnvironment = getenv();
	unset($fixtureEnvironment['REMASTER_CORE_PATH']);
	foreach (array('smoke' => 'remaster-cli-ok: 10 checks', 'oil' => 'remaster-oil-ok') as $entry => $expected)
	{
		[, $output] = remaster_run(array($php, $run.'/bin/'.$entry.'.php'), sys_get_temp_dir(), $run.'/verification-logs/'.$entry.'.log', $fixtureEnvironment);
		if (rtrim($output, "\r\n") !== $expected)
		{
			throw new RuntimeException('Unexpected '.$entry.' output: '.$output);
		}
	}
	$environment = $fixtureEnvironment;
	$environment['REMASTER_CORE_PATH'] = $run.'/does-not-exist/';
	[$status, $output] = remaster_run(array($php, $run.'/bin/smoke.php'), sys_get_temp_dir(), $run.'/verification-logs/invalid-path.log', $environment, false);
	if ($status === 0 or ! str_contains($output, 'Invalid application or core path'))
	{
		throw new RuntimeException('An invalid core path was not rejected clearly.');
	}

	$listener = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
	if ($listener === false)
	{
		throw new RuntimeException('Could not allocate a local HTTP port: '.$errorMessage);
	}
	$address = stream_socket_get_name($listener, false);
	fclose($listener);
	$server = proc_open(array($php, '-S', $address, '-t', $run.'/public', $run.'/public/index.php'), array(
		0 => array('pipe', 'r'),
		1 => array('file', $run.'/verification-logs/http-server.log', 'wb'),
		2 => array('redirect', 1),
	), $pipes, sys_get_temp_dir(), $fixtureEnvironment);
	if ( ! is_resource($server))
	{
		throw new RuntimeException('Could not start the PHP HTTP server.');
	}
	fclose($pipes[0]);
	$response = null;
	for ($attempt = 0; $attempt < 40; $attempt++)
	{
		$response = remaster_http('http://'.$address.'/');
		if ($response !== null)
		{
			break;
		}
		if ( ! proc_get_status($server)['running'])
		{
			throw new RuntimeException('PHP HTTP server exited; see verification-logs/http-server.log.');
		}
		usleep(100000);
	}
	$missing = remaster_http('http://'.$address.'/missing/route');
	file_put_contents($run.'/verification-logs/http-results.json', json_encode(array('root' => $response, 'missing' => $missing), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
	if ($response !== array(200, 'remaster-ok') or $missing !== array(404, 'not-found'))
	{
		throw new RuntimeException('HTTP 200/404 dispatch did not match the fixture responses.');
	}
	echo 'PASS: Composer layout, production bootstrap, 10 compatibility checks, Oil, invalid paths, HTTP 200/404. Evidence: '.$run."\n";
}
catch (Throwable $error)
{
	fwrite(STDERR, 'FAIL: '.$error->getMessage()."\nEvidence: ".$run."\n");
	$failed = true;
}
finally
{
	if (is_resource($server))
	{
		proc_terminate($server);
		proc_close($server);
	}
}

exit(isset($failed) ? 1 : 0);

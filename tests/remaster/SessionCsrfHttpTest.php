<?php
declare(strict_types=1);

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;

final class SessionCsrfHttpTest extends TestCase
{
	private mixed $server = null;
	private array $pipes = array();
	private string $url;
	private string $app;

	protected function tearDown(): void
	{
		if (is_resource($this->server))
		{
			proc_terminate($this->server);
			foreach ($this->pipes as $pipe)
			{
				fclose($pipe);
			}
			proc_close($this->server);
		}
		if (isset($this->app) and CodeCoverage::instance()->isActive())
		{
			$reports = glob($this->app.'coverage/*.cov');
			self::assertNotEmpty($reports, 'The HTTP fixture must export real child coverage.');
			foreach ($reports as $report)
			{
				$raw = unserialize(file_get_contents($report), array('allowed_classes' => false));
				self::assertIsArray($raw);
				CodeCoverage::instance()->codeCoverage()->append(RawCodeCoverageData::fromLineCoverage($raw), self::class.'::'.$this->nameWithDataSet());
				unlink($report);
			}
		}
	}

	private function start(string $driver): void
	{
		$this->app = FUEL_TEST_TMP.'csrf-http-'.bin2hex(random_bytes(5)).DIRECTORY_SEPARATOR;
		foreach (array('config', 'public', 'packages', 'sessions', 'logs', 'coverage') as $directory)
		{
			mkdir($this->app.$directory, 0700, true);
		}
		$config = array(
			'locale' => 'C', 'base_url' => 'http://127.0.0.1/', 'index_file' => false,
			'log_threshold' => 0, 'profiling' => false,
			'security' => array('uri_filter' => array(), 'input_filter' => array(), 'output_filter' => array(),
				'csrf_mode' => 'session', 'csrf_autoload' => true, 'csrf_bad_request_on_fail' => true,
				'csrf_keys' => array('current' => str_repeat('synthetic-fixture-key-', 2))),
		);
		file_put_contents($this->app.'config/config.php', '<?php $config = '.var_export($config, true).';
$config["security"]["csrf_exemptions"] = array(array("method" => "POST", "uri" => "webhook", "verify" => static function () {
    $signature = Input::headers("X-Fixture-Signature", "");
    return is_string($signature) && hash_equals(hash_hmac("sha256", Input::raw(), "synthetic-webhook-secret"), $signature);
}));
return $config;');
		$session = array('driver' => $driver, 'match_ua' => false, 'cookie_http_only' => true, 'cookie_same_site' => 'Lax',
			'encrypt_cookie' => true, 'rotation_time' => false,
			'file' => array('cookie_name' => 'fuelfid', 'path' => $this->app.'sessions', 'gc_probability' => 0));
		file_put_contents($this->app.'config/session.php', '<?php return '.var_export($session, true).';');
		file_put_contents($this->app.'config/crypt.php', '<?php return '.var_export(array('sodium' => array('cipherkey' => bin2hex(random_bytes(32)))), true).';');
		file_put_contents($this->app.'config/routes.php', '<?php return array();');
		$listener = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
		self::assertIsResource($listener, $error);
		$address = stream_socket_get_name($listener, false);
		fclose($listener);
		$this->url = 'http://'.$address;
		$environment = getenv();
		$environment['FUEL_CSRF_FIXTURE_APP'] = $this->app;
		if (CodeCoverage::instance()->isActive())
		{
			$environment['FUEL_CSRF_COVERAGE_PATH'] = $this->app.'coverage';
		}
		$this->server = proc_open(array(PHP_BINARY, '-d', 'pcov.enabled=0', '-S', $address, __DIR__.'/fixtures/csrf-http-router.php'), array(0 => array('pipe', 'r'), 1 => array('file', $this->app.'server.log', 'a'), 2 => array('file', $this->app.'server.log', 'a')), $this->pipes, null, $environment);
		self::assertIsResource($this->server);
		$deadline = microtime(true) + 5;
		do
		{
			$socket = @stream_socket_client('tcp://'.$address, $errno, $error, 0.1);
			if ($socket)
			{
				fclose($socket);
				return;
			}
			usleep(10000);
		} while (microtime(true) < $deadline);
		self::fail('CSRF HTTP fixture did not start: '.file_get_contents($this->app.'server.log'));
	}

	private function request(string $path, string $method = 'GET', array $cookies = array(), mixed $body = null, array $headers = array()): array
	{
		$curl = curl_init($this->url.'/'.$path);
		$received = array();
		$lines = array();
		foreach ($headers as $name => $value)
		{
			$lines[] = $name.': '.$value;
		}
		if ($cookies)
		{
			$pairs = array();
			foreach ($cookies as $name => $value)
			{
				$pairs[] = $name.'='.$value;
			}
			$lines[] = 'Cookie: '.implode('; ', $pairs);
		}
		curl_setopt_array($curl, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 5,
			CURLOPT_HTTPHEADER => $lines, CURLOPT_HEADERFUNCTION => static function ($handle, $line) use (&$received) {
				$received[] = trim($line);
				return strlen($line);
			}));
		if ($body !== null)
		{
			curl_setopt($curl, CURLOPT_POSTFIELDS, is_array($body) ? http_build_query($body) : $body);
		}
		$output = curl_exec($curl);
		self::assertNotFalse($output, curl_error($curl));
		$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		unset($curl);
		foreach ($received as $line)
		{
			if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $line, $parts))
			{
				$cookies[$parts[1]] = $parts[2];
			}
		}
		$data = json_decode($output, true);
		self::assertIsArray($data, $output."\n".file_get_contents($this->app.'server.log'));
		return array('status' => $status, 'data' => $data, 'cookies' => $cookies, 'headers' => $received);
	}

	public static function drivers(): array
	{
		return array(array('file'), array('cookie'));
	}

	#[DataProvider('drivers')]
	public function testProductionSessionLifecycleAndRequestPolicy(string $driver): void
	{
		$this->start($driver);
		$first = $this->request('token');
		self::assertSame(200, $first['status']);
		$token = $first['data']['token'];
		$cookies = $first['cookies'];
		self::assertCount(1, $cookies, 'Session mode must not issue a readable CSRF cookie.');
		self::assertStringContainsString('httponly', strtolower(implode("\n", $first['headers'])));
		self::assertStringContainsString('samesite=lax', strtolower(implode("\n", $first['headers'])));
		self::assertStringContainsString('Cache-Control: private, no-store', implode("\n", $first['headers']));
		$tokenHeader = array('X-CSRF-Token' => $token);

		foreach (array('POST', 'PUT', 'PATCH', 'DELETE') as $method)
		{
			$headers = array('Content-Type' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest');
			self::assertSame(403, $this->request('write', $method, $cookies, '{}', $headers)['status']);
			self::assertSame(200, $this->request('write', $method, $cookies, json_encode(array('fuel_csrf_token' => $token)), $headers)['status']);
			self::assertSame(200, $this->request('write', $method, $cookies, '{}', $headers + $tokenHeader)['status']);
		}
		self::assertSame(403, $this->request('write?fuel_csrf_token='.rawurlencode($token), 'POST', $cookies, '')['status']);
		self::assertSame(200, $this->request('write', 'POST', $cookies, array('fuel_csrf_token' => $token), array('Content-Type' => 'application/x-www-form-urlencoded'))['status']);
		$other = $this->request('token');
		self::assertSame(403, $this->request('write', 'POST', $other['cookies'], '', $tokenHeader)['status']);

		// Session transport cannot be fixed through a URL or Session-Id header.
		$name = array_key_first($cookies);
		$injected = $this->request('token?'.http_build_query(array($name => rawurldecode($cookies[$name]))), 'GET', array(), null, array('Session-Id' => rawurldecode($cookies[$name])));
		self::assertNotSame($first['data']['session_id'], $injected['data']['session_id']);
		self::assertSame(403, $this->request('write', 'POST', $injected['cookies'], '', $tokenHeader)['status']);

		// Separate page loads and repeated submissions do not invalidate each other.
		$tab = $this->request('token', 'GET', $cookies);
		self::assertNotSame($token, $tab['data']['token']);
		self::assertSame(200, $this->request('write', 'POST', $tab['cookies'], '', $tokenHeader)['status']);
		$automatic = $this->request('rotate-automatic', 'POST', $tab['cookies'], '', $tokenHeader);
		self::assertNotSame($first['data']['session_id'], $automatic['data']['session_id']);
		self::assertSame(200, $this->request('write', 'POST', $automatic['cookies'], '', $tokenHeader)['status']);

		$login = $this->request('login', 'POST', $automatic['cookies'], '', $tokenHeader);
		self::assertSame(200, $login['status']);
		self::assertTrue($login['data']['authenticated']);
		self::assertSame(403, $this->request('write', 'POST', $login['cookies'], '', $tokenHeader)['status']);
		$authenticatedHeader = array('X-CSRF-Token' => $login['data']['token']);
		self::assertSame(200, $this->request('write', 'POST', $login['cookies'], '', $authenticatedHeader)['status']);
		$logout = $this->request('logout', 'POST', $login['cookies'], '', $authenticatedHeader);
		self::assertSame(200, $logout['status']);
		self::assertFalse($logout['data']['authenticated']);
		self::assertSame(403, $this->request('write', 'POST', $logout['cookies'], '', $authenticatedHeader)['status']);

		$payload = '{"event":"synthetic"}';
		self::assertSame(403, $this->request('webhook', 'POST', array(), $payload, array('Content-Type' => 'application/json'))['status']);
		$verified = $this->request('webhook', 'POST', array(), $payload, array('Content-Type' => 'application/json', 'X-Fixture-Signature' => hash_hmac('sha256', $payload, 'synthetic-webhook-secret')));
		self::assertSame(200, $verified['status'], json_encode($verified['data']));
		self::assertSame(403, $this->request('write', 'POST', array(), $payload, array('Content-Type' => 'application/json', 'X-Fixture-Signature' => hash_hmac('sha256', $payload, 'synthetic-webhook-secret')))['status']);

		$expired = $this->request('expire-session', 'POST', $logout['cookies'], '', array('X-CSRF-Token' => $logout['data']['token']));
		self::assertSame(200, $expired['status']);
		self::assertSame(403, $this->request('write', 'POST', $expired['cookies'], '', array('X-CSRF-Token' => $expired['data']['token']))['status']);
	}

	public function testConcurrentFileSessionRequestsKeepBothTokensUsable(): void
	{
		$this->start('file');
		$first = $this->request('token');
		$environment = getenv();
		$environment['FUEL_CSRF_FIXTURE_APP'] = $this->app;
		$environment['FUEL_CSRF_COOKIES'] = json_encode(array_map('rawurldecode', $first['cookies']), JSON_THROW_ON_ERROR);
		$workers = array();
		try
		{
			foreach (array('a', 'b') as $id)
			{
				$environment['FUEL_CSRF_WORKER'] = $id;
				$process = proc_open(array(PHP_BINARY, __DIR__.'/fixtures/csrf-http-router.php'), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes, null, $environment);
				self::assertIsResource($process);
				$workers[] = array($process, $pipes);
			}
			foreach ($workers as [$process, $pipes])
			{
				stream_set_timeout($pipes[1], 8);
				$output = stream_get_contents($pipes[1]);
				$error = stream_get_contents($pipes[2]);
				foreach ($pipes as $pipe)
				{
					fclose($pipe);
				}
				self::assertSame(0, proc_close($process), $output.$error);
				$data = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
				self::assertSame(200, $this->request('write', 'POST', $first['cookies'], '', array('X-CSRF-Token' => $data['token']))['status']);
			}
		}
		finally
		{
			foreach ($workers as [$process, $pipes])
			{
				if (is_resource($process))
				{
					proc_terminate($process);
					foreach ($pipes as $pipe)
					{
						is_resource($pipe) and fclose($pipe);
					}
					proc_close($process);
				}
			}
		}
	}
}

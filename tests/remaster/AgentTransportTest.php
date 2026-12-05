<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__.'/AgentTestCase.php';

final class AgentTransportTest extends AgentTestCase
{
	private static string $certificate;
	private static string $privateKey;
	private mixed $process = null;
	private array $pipes = array();
	private string $url;
	private string $requestLog;

	public static function setUpBeforeClass(): void
	{
		$config = FUEL_TEST_TMP.'tls.cnf';
		file_put_contents($config, "[req]\ndistinguished_name=dn\nprompt=no\nreq_extensions=v3\n[dn]\nCN=localhost\n[v3]\nsubjectAltName=DNS:localhost\nbasicConstraints=critical,CA:TRUE\nkeyUsage=digitalSignature,keyEncipherment,keyCertSign\nextendedKeyUsage=serverAuth\n");
		$key = openssl_pkey_new(array('private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $config));
		$csr = openssl_csr_new(array('commonName' => 'localhost'), $key, array('config' => $config, 'digest_alg' => 'sha256', 'req_extensions' => 'v3'));
		$certificate = openssl_csr_sign($csr, null, $key, 1, array('config' => $config, 'digest_alg' => 'sha256', 'x509_extensions' => 'v3'));
		self::$certificate = FUEL_TEST_TMP.'agent-test-ca.pem';
		self::$privateKey = FUEL_TEST_TMP.'agent-test-key.pem';
		if ( ! openssl_x509_export_to_file($certificate, self::$certificate) or ! openssl_pkey_export_to_file($key, self::$privateKey))
		{
			throw new \RuntimeException('Could not create the local TLS fixture certificate.');
		}
	}

	protected function setUp(): void
	{
		parent::setUp();
		$this->requestLog = FUEL_TEST_TMP.'agent-requests-'.bin2hex(random_bytes(6)).'.log';
		$this->startServer();
		$this->configure(array('browscap' => array(
			'method' => 'curl',
			'url' => $this->url.'/valid',
			'ca_file' => self::$certificate,
			'connect_timeout' => 1,
			'timeout' => 2,
		)));
	}

	protected function tearDown(): void
	{
		$this->stopServer();
		parent::tearDown();
	}

	private function startServer(bool $silent = false): void
	{
		$command = array(PHP_BINARY, __DIR__.'/fixtures/agent-https-server.php', self::$certificate, self::$privateKey, __DIR__.'/fixtures/browscap.ini', $this->requestLog);
		$environment = getenv();
		$environment['FUEL_AGENT_FIXTURE_SILENT'] = $silent ? '1' : '0';
		$this->process = proc_open($command, array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $this->pipes, null, $environment);
		if ( ! is_resource($this->process))
		{
			throw new \RuntimeException('Could not start the loopback TLS fixture.');
		}
		stream_set_timeout($this->pipes[1], 3);
		$address = trim(fgets($this->pipes[1]) ?: '');
		if ( ! preg_match('/^127\.0\.0\.1:([0-9]+)$/', $address, $match))
		{
			$this->stopServer();
			throw new \RuntimeException('The loopback TLS fixture did not start.');
		}
		$this->url = 'https://localhost:'.$match[1];
	}

	private function stopServer(): void
	{
		if (is_resource($this->process))
		{
			proc_terminate($this->process);
			foreach ($this->pipes as $pipe)
			{
				fclose($pipe);
			}
			proc_close($this->process);
			$this->process = null;
		}
	}

	#[DataProvider('transportNames')]
	public function testVerifiedHttpsRefreshPublishesAUsableSnapshot($method): void
	{
		$this->configure(array('browscap' => array('method' => $method)));
		self::assertTrue(AgentProbe::refresh_browscap());
		self::assertSame('Remaster Browser', AgentProbe::browser());
		self::assertSame(array('/valid'), file($this->requestLog, FILE_IGNORE_NEW_LINES));
	}

	public static function transportNames(): array
	{
		return array(array('curl'), array('wrapper'));
	}

	#[DataProvider('failedResponses')]
	public function testFailedResponsesRetainTheLastGoodSnapshot($path, $message): void
	{
		AgentProbe::refresh_browscap();
		$before = $this->snapshot();
		$this->configure(array('browscap' => array('url' => $this->url.$path, 'max_bytes' => 1024)));
		try
		{
			AgentProbe::refresh_browscap();
			self::fail('The candidate response must be rejected.');
		}
		catch (\FuelException $error)
		{
			self::assertStringContainsString($message, $error->getMessage());
			self::assertSame($before, $this->snapshot());
			self::assertSame('Remaster Browser', AgentProbe::browser());
			self::assertSame(array('/valid', $path), file($this->requestLog, FILE_IGNORE_NEW_LINES));
		}
	}

	public static function failedResponses(): array
	{
		return array(
			'downgrade redirect' => array('/redirect', 'HTTP 302'),
			'HTTPS redirect' => array('/redirect-secure', 'HTTP 302'),
			'HTTP failure' => array('/status', 'HTTP 503'),
			'invalid database' => array('/invalid', 'INI database'),
			'unadvertised oversized body' => array('/large', 'max_bytes'),
		);
	}

	public function testUntrustedCertificateIsRejected(): void
	{
		$this->configure(array('browscap' => array('ca_file' => null)));
		$this->expectException(\FuelException::class);
		$this->expectExceptionMessage('HTTPS transfer failed');
		AgentProbe::refresh_browscap();
	}

	public function testCertificateHostnameMustMatch(): void
	{
		$this->configure(array('browscap' => array('url' => str_replace('localhost', '127.0.0.1', $this->url).'/valid')));
		$this->expectException(\FuelException::class);
		$this->expectExceptionMessage('HTTPS transfer failed');
		AgentProbe::refresh_browscap();
	}

	public function testReadDeadlineInterruptsAStalledResponseAndKeepsOldData(): void
	{
		AgentProbe::refresh_browscap();
		$before = $this->snapshot();
		$this->configure(array('browscap' => array('url' => $this->url.'/slow', 'timeout' => 0.15)));
		$start = hrtime(true);
		try
		{
			AgentProbe::refresh_browscap();
			self::fail('A stalled body must time out.');
		}
		catch (\FuelException $error)
		{
			self::assertStringContainsString('HTTPS transfer failed', $error->getMessage());
			self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9);
			self::assertSame($before, $this->snapshot());
		}
	}

	public function testConnectionDeadlineIncludesATlsHandshakeStall(): void
	{
		$this->stopServer();
		$this->startServer(true);
		$this->configure(array('browscap' => array('url' => $this->url.'/valid', 'connect_timeout' => 0.15, 'timeout' => 3)));
		$start = hrtime(true);
		try
		{
			AgentProbe::refresh_browscap();
			self::fail('A stalled TLS handshake must time out.');
		}
		catch (\FuelException $error)
		{
			self::assertStringContainsString('HTTPS transfer failed', $error->getMessage());
			self::assertLessThan(1.0, (hrtime(true) - $start) / 1e9);
		}
	}
}

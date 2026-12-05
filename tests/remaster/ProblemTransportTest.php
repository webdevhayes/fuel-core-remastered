<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

final class ProblemTransportTest extends TestCase
{
	public function testHttpStatusHeadersRedactionAndProfilerIsolation(): void
	{
		$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
		self::assertIsResource($socket);
		$address = stream_socket_get_name($socket, false);
		fclose($socket);
		$log = FUEL_TEST_TMP.'problem-server.log';
		$process = proc_open(array(PHP_BINARY, '-S', $address, __DIR__.'/fixtures/problem-server.php'), array(0 => array('pipe', 'r'), 1 => array('file', $log, 'a'), 2 => array('file', $log, 'a')), $pipes);
		self::assertIsResource($process);
		try
		{
			for ($attempt = 0; $attempt < 100; $attempt++)
			{
				$probe = @fsockopen('tcp://'.$address, -1, $errno, $error, 0.1);
				if (is_resource($probe)) { fclose($probe); break; }
				usleep(20000);
			}
			self::assertLessThan(100, $attempt, file_get_contents($log));
			foreach (array('/fatal' => 500, '/http' => 404, '/explicit' => 422) as $path => $status)
			{
				[$code, $headers, $body] = $this->get('http://'.$address.$path, 'application/problem+json');
				self::assertSame($status, $code, file_get_contents($log));
				self::assertStringContainsString('Content-Type: application/problem+json', $headers);
				self::assertStringContainsString('Vary: Accept', $headers);
				$data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
				self::assertSame($status, $data['status']);
				self::assertStringNotContainsString('secret', $body);
				self::assertStringNotContainsString('<', $body);
				self::assertStringNotContainsString('profiler', strtolower($body));
			}
			[$status, $headers, $body] = $this->get('http://'.$address.'/legacy', 'application/problem+json');
			self::assertSame(404, $status, file_get_contents($log));
			self::assertStringNotContainsString('application/problem+json', $headers);
			self::assertStringContainsString('404 - Page not found!', $body);
		}
		finally
		{
			proc_terminate($process);
			foreach ($pipes as $pipe) fclose($pipe);
			proc_close($process);
		}
	}

	private function get(string $url, string $accept): array
	{
		$curl = curl_init($url);
		curl_setopt_array($curl, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 5, CURLOPT_HTTPHEADER => array('Accept: '.$accept)));
		$result = curl_exec($curl);
		self::assertIsString($result, curl_error($curl));
		$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$length = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
		return array($status, substr($result, 0, $length), substr($result, $length));
	}

	public function testCliExceptionsKeepNonzeroExitAndNeverEmitProblemJson(): void
	{
		foreach (array('RuntimeException', 'HttpNotFoundException') as $exception)
		{
			$script = FUEL_TEST_TMP.'problem-cli-'.$exception.'.php';
			file_put_contents($script, '<?php require '.var_export(__DIR__.'/bootstrap.php', true).'; Config::set("errors.problem_details.enabled", true); $_SERVER["HTTP_ACCEPT"]="application/problem+json"; set_exception_handler(array("Errorhandler", "exception_handler")); throw new '.$exception.'("cli fixture error");');
			$process = proc_open(array(PHP_BINARY, $script), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
			self::assertIsResource($process);
			fclose($pipes[0]);
			$output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
			fclose($pipes[1]); fclose($pipes[2]);
			self::assertSame(1, proc_close($process), $output);
			self::assertStringContainsString('cli fixture error', $output);
			self::assertStringNotContainsString('about:blank', $output);
		}
	}
}

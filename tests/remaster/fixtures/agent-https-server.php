<?php
// Disposable loopback-only TLS fixture. The client under test must trust the
// generated certificate and verify its hostname; no public service is used.

[$script, $certificate, $privateKey, $database, $requestLog] = $argv;
$context = stream_context_create(array('ssl' => array(
	'local_cert' => $certificate,
	'local_pk' => $privateKey,
)));
$server = stream_socket_server('tcp://127.0.0.1:0', $error, $message, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if ($server === false)
{
	fwrite(STDERR, $message);
	exit(1);
}
fwrite(STDOUT, stream_socket_get_name($server, false)."\n");
fflush(STDOUT);

while ($client = @stream_socket_accept($server, 10))
{
	stream_set_timeout($client, 3);
	if (getenv('FUEL_AGENT_FIXTURE_SILENT') === '1')
	{
		usleep(2000000);
		fclose($client);
		continue;
	}
	if (@stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true)
	{
		fclose($client);
		continue;
	}
	$request = fgets($client, 8192);
	while (($header = fgets($client, 8192)) !== false and trim($header) !== '') { }
	$path = explode(' ', $request ?: '')[1] ?? '/';
	file_put_contents($requestLog, $path."\n", FILE_APPEND);
	$status = '200 OK';
	$headers = '';
	$body = file_get_contents($database);
	switch ($path)
	{
		case '/redirect':
			$status = '302 Found';
			$headers = "Location: http://127.0.0.1/never-follow\r\n";
			$body = '';
			break;
		case '/redirect-secure':
			$status = '302 Found';
			$port = explode(':', stream_socket_get_name($server, false))[1];
			$headers = 'Location: https://localhost:'.$port."/valid\r\n";
			$body = '';
			break;
		case '/status':
			$status = '503 Service Unavailable';
			$body = 'service unavailable';
			break;
		case '/invalid':
			$body = '<html>upstream error</html>';
			break;
		case '/large':
			$body = str_repeat('x', 32768);
			break;
		case '/slow':
			@fwrite($client, "HTTP/1.1 200 OK\r\nConnection: close\r\nContent-Length: 10000\r\n\r\nstart");
			usleep(2000000);
			fclose($client);
			continue 2;
	}
	// /large intentionally has no Content-Length; the write callback must
	// enforce its cap even when the server does not advertise a body size.
	if ($path !== '/large')
	{
		$headers .= 'Content-Length: '.strlen($body)."\r\n";
	}
	@fwrite($client, 'HTTP/1.1 '.$status."\r\nConnection: close\r\n".$headers."\r\n".$body);
	fclose($client);
}

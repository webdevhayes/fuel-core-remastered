<?php
require __DIR__.'/bootstrap.php';
companion_load('email');

function companion_smtp(callable $operation, string $mode = 'accept'): array
{
	$prefix = APPPATH.'smtp-'.bin2hex(random_bytes(4));
	$process = proc_open(array(PHP_BINARY, __DIR__.'/smtp-server.php', $prefix.'.ready', $prefix.'.json', $mode), array(0 => array('pipe', 'r'), 1 => array('file', $prefix.'.log', 'wb'), 2 => array('redirect', 1)), $pipes, APPPATH);
	if ( ! is_resource($process))
	{
		throw new RuntimeException('Could not launch local SMTP capture.');
	}
	fclose($pipes[0]);
	try
	{
		$deadline = microtime(true) + 5;
		while ( ! is_file($prefix.'.ready'))
		{
			if (microtime(true) >= $deadline or ! proc_get_status($process)['running'])
			{
				throw new RuntimeException('Local SMTP fixture did not become ready.');
			}
			usleep(10000);
			clearstatcache();
		}
		$address = trim(file_get_contents($prefix.'.ready'));
		$port = (int) substr($address, strrpos($address, ':') + 1);
		$operation(Email::forge(array('driver' => 'smtp', 'newline' => "\r\n", 'wordwrap' => false, 'smtp' => array('host' => '127.0.0.1', 'port' => $port, 'timeout' => 2))));
		$deadline = microtime(true) + 5;
		while ( ! is_file($prefix.'.json'))
		{
			if (microtime(true) >= $deadline)
			{
				throw new RuntimeException('Local SMTP capture did not finish.');
			}
			usleep(10000);
			clearstatcache();
		}
		return json_decode(file_get_contents($prefix.'.json'), true, 512, JSON_THROW_ON_ERROR);
	}
	finally
	{
		proc_get_status($process)['running'] and proc_terminate($process);
		proc_close($process);
	}
}

$body = ".First line\r\n..Second line\r\n.\r\nFinal line";
$capture = companion_smtp(static function ($email) use ($body) {
	companion_same(true, $email->from('sender@example.test', 'Synthetic sender')->to('recipient@example.test')->bcc('hidden@example.test')->subject('Synthetic message')->body($body)->send(), 'SMTP accepts a complete local message');
});
[$headers, $capturedBody] = explode("\r\n\r\n", $capture['message'], 2);
companion_same($body."\r\n", $capturedBody, 'SMTP dot transparency preserves the original body');
companion_check(in_array('RCPT TO:<hidden@example.test>', $capture['commands'], true), 'Bcc recipient is included in SMTP envelope');
companion_check( ! preg_match('/^Bcc:/im', $headers), 'Bcc recipient is omitted from delivered headers');
companion_check(in_array('MAIL FROM:<sender@example.test>', $capture['commands'], true), 'SMTP uses the intended envelope sender');

$attachment = "Synthetic attachment\nwith UTF-8: café";
$capture = companion_smtp(static function ($email) use ($attachment) {
	companion_same(true, $email->from('sender@example.test')->to('recipient@example.test')->subject('Résumé fixture')->html_body('<p>Synthetic <strong>HTML</strong></p>')->alt_body('Synthetic HTML')->string_attach($attachment, 'fixture.txt', null, false, 'text/plain')->send(), 'SMTP sends multipart HTML, alternative text and attachment');
});
companion_check(str_contains($capture['message'], 'Content-Type: multipart/mixed'), 'Multipart attachment header is emitted');
companion_check(str_contains($capture['message'], 'Content-Type: text/html'), 'HTML body MIME part is emitted');
companion_check(str_contains($capture['message'], 'Content-Type: text/plain'), 'Alternative text MIME part is emitted');
companion_check(str_contains($capture['message'], base64_encode($attachment)), 'Attachment content survives base64 transfer');
companion_check(str_contains(mb_decode_mimeheader($capture['message']), 'Résumé fixture'), 'Unicode subject survives MIME header encoding');

$binary = "Synthetic binary\0payload";
$capture = companion_smtp(static function ($email) use ($binary) {
	$email->set_config('encoding', 'base64')->from('sender@example.test')->to('recipient@example.test')->subject('Base64 fixture')->body($binary)->send();
});
[$headers, $capturedBody] = explode("\r\n\r\n", $capture['message'], 2);
companion_check(str_contains($headers, 'Content-Transfer-Encoding: base64'), 'Single-part encoded body declares its transfer encoding');
companion_same($binary, base64_decode($capturedBody, true), 'Single-part base64 body decodes exactly');

$capture = companion_smtp(static function ($email) {
	$email->set_config('newline', "\n")->set_config('encode_headers', false)->from('sender@example.test', 'Name "with quotes"')->to('recipient@example.test')->subject('Line-ending fixture')->body("First\n.\rSecond\r\n..Third")->string_attach('Synthetic quoted attachment', 'fixture "quoted".txt', null, false, 'text/plain')->send();
});
companion_check(str_contains($capture['message'], '"Name \\"with quotes\\"" <sender@example.test>'), 'Display name quotes are escaped');
companion_check(str_contains($capture['message'], 'filename="fixture \\"quoted\\".txt"'), 'Attachment filename quotes are escaped');
companion_check( ! preg_match('/(?<!\r)\n|\r(?!\n)/', $capture['message']), 'SMTP normalizes all wire line endings to CRLF');
companion_check(str_contains($capture['message'], "First\r\n.\r\nSecond\r\n..Third"), 'Mixed line endings cannot terminate SMTP DATA prematurely');

$capture = companion_smtp(static function ($email) {
	companion_throws(Email\SmtpCommandFailureException::class, static fn() => $email->from('sender@example.test')->to('recipient@example.test')->subject('Rejected fixture')->body('No delivery')->send(), 'SMTP recipient rejection is visible to caller');
}, 'reject');
companion_check( ! in_array('DATA', $capture['commands'], true), 'Rejected recipient prevents message data transmission');
$capture = companion_smtp(static function ($email) {
	companion_throws(EmailSendingFailedException::class, static fn() => $email->from('sender@example.test')->to('recipient@example.test')->subject('Interrupted fixture')->body(str_repeat('Synthetic interrupted body. ', 131072))->send(), 'Connection closure during SMTP DATA reports delivery failure');
}, 'close-data');
companion_same('', $capture['message'], 'Interrupted SMTP fixture received no complete message');

class CompanionQuitFailure extends Email\Email_Driver_Smtp
{
	public bool $quitAttempted = false;
	protected function smtp_send($data, $expecting, $return_number = false)
	{
		if ($data === 'QUIT')
		{
			$this->quitAttempted = true;
			throw new Email\SmtpCommandFailureException('Synthetic QUIT write failure after acceptance.');
		}
		return parent::smtp_send($data, $expecting, $return_number);
	}
}
$capture = companion_smtp(static function ($email) {
	// Use a real SMTP conversation and positive DATA reply, then inject a
	// deterministic teardown write failure. The transport must retain success.
	$mail = new CompanionQuitFailure($email->get_config(null));
	companion_same(true, $mail->from('sender@example.test')->to('recipient@example.test')->subject('Accepted fixture')->body('Accepted synthetic message')->send(), 'QUIT failure cannot undo a successful DATA acceptance');
	companion_same(true, $mail->quitAttempted, 'Accepted-message regression exercised failed QUIT');
});
companion_check(str_contains($capture['message'], 'Accepted synthetic message'), 'Server received the complete message before failed cleanup');

$serverName = $_SERVER['SERVER_NAME'];
try
{
	$_SERVER['SERVER_NAME'] = "localhost\r\nMAIL FROM:<injected@example.test>";
	$capture = companion_smtp(static function ($email) {
		companion_throws(Email\SmtpCommandFailureException::class, static fn() => $email->from('sender@example.test')->to('recipient@example.test')->subject('Hostname injection fixture')->body('No delivery')->send(false), 'EHLO/HELO command injection is rejected independently of address validation');
	});
	companion_same(array(), $capture['commands'], 'No injected SMTP command reaches the server');
}
finally
{
	$_SERVER['SERVER_NAME'] = $serverName;
}

$capture = companion_smtp(static function ($email) {
	$password = 'synthetic-only-rejected-password';
	$email->set_config('smtp.username', 'synthetic-auth-user')->set_config('smtp.password', $password)->from('sender@example.test')->to('recipient@example.test')->subject('AUTH rejection fixture')->body('No delivery');
	$ignoreArguments = ini_set('zend.exception_ignore_args', '0');
	try
	{
		$exception = companion_throws(Email\SmtpAuthenticationFailedException::class, static fn() => $email->send(), 'SMTP authentication rejection remains visible');
		$diagnostic = $exception->__toString();
		companion_check( ! str_contains($diagnostic, $password) and ! str_contains($diagnostic, base64_encode($password)), 'Exception chain and argument traces do not expose the password');
		companion_check( ! str_contains($diagnostic, 'rejected synthetic credential'), 'Untrusted SMTP reply text is absent from diagnostics');
		companion_check(str_contains($exception->getPrevious()->getMessage(), 'received 535'), 'Redacted diagnostic retains useful SMTP status');
	}
	finally
	{
		ini_set('zend.exception_ignore_args', $ignoreArguments);
	}
}, 'auth-reject');
companion_check( ! in_array('DATA', $capture['commands'], true), 'Failed authentication prevents DATA transmission');

$newMail = static fn() => Email::forge(array('driver' => 'noop', 'encode_headers' => false))->from('sender@example.test')->to('recipient@example.test')->subject('Safe fixture')->body('Synthetic body');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->header('X-Test', "safe\r\nBcc: injected@example.test")->send(), 'CRLF in a custom header is rejected');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->header("X-Test\r\nBcc", 'injected@example.test')->send(), 'CRLF in a header name is rejected');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->subject("safe\r\nBcc: injected@example.test")->send(), 'CRLF in a subject is rejected with encoding disabled');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->from('sender@example.test', "name\r\nBcc: injected@example.test")->send(), 'CRLF in sender display name is rejected');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->to('recipient@example.test', "name\r\nBcc: injected@example.test")->send(), 'CRLF in recipient display name is rejected');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->return_path("sender@example.test\r\nRCPT TO:<injected@example.test>")->send(false), 'Envelope injection is rejected even when optional address validation is disabled');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->to("recipient@example.test\r\nDATA")->send(false), 'Recipient command injection is rejected even when optional validation is disabled');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->reply_to('invalid-address')->send(), 'Reply-To address participates in validation');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->from('invalid-address')->send(), 'Sender address participates in validation');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->return_path('invalid-address')->send(), 'Return path participates in validation');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->string_attach('Synthetic attachment', "fixture\r\nX-Injected: value.txt")->send(), 'Attachment filename cannot introduce headers');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->string_attach('Synthetic attachment', 'fixture.txt', null, false, "text/plain\r\nX-Injected: value")->send(), 'Attachment MIME type cannot introduce headers');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->set_config('useragent', "fixture\r\nX-Injected: value")->send(), 'Configuration headers receive the same boundary validation');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->to('invalid-address')->send(), 'Invalid recipient is rejected');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->set_config('newline', "\r\nX-Injected: value")->send(), 'Unsafe configured line separator is rejected');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->set_config('force_to', "recipient@example.test\r\nDATA")->send(false), 'Force-to transport override receives control-character validation');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->string_attach('Synthetic attachment', 'fixture.txt', "inline\r\nX-Injected: value", true)->send(), 'Inline content id cannot introduce headers');
companion_throws(EmailValidationFailedException::class, static fn() => $newMail()->to(array('email' => 'recipient@example.test', 'name' => "name\r\nBcc: injected@example.test"))->send(), 'Structured recipient form cannot bypass name validation');

// Both native transports use a local PHP capture command, never a real MTA.
$nativeCapture = APPPATH.'native-mail.json';
$captureCommand = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/native-mail-capture.php').' '.escapeshellarg($nativeCapture);
$sendmail = static fn($exit = 0) => Email::forge(array('driver' => 'sendmail', 'sendmail_path' => $captureCommand.' '.$exit, 'newline' => "\r\n"))->from('sender@example.test')->to('recipient@example.test')->subject('Native fixture')->body('Synthetic local sendmail');
companion_same(true, $sendmail()->return_path('bounce+tag@example.test')->send(), 'Sendmail writes to the local capture process');
$native = json_decode(file_get_contents($nativeCapture), true, 512, JSON_THROW_ON_ERROR);
companion_same(array('-oi', '-f', 'bounce+tag@example.test', '-t'), $native['arguments'], 'Sendmail envelope is exactly one command argument');
companion_check(str_contains($native['message'], 'Synthetic local sendmail'), 'Native transport receives the composed body');
companion_throws(Email\SendmailFailedException::class, static fn() => $sendmail(75)->send(), 'Nonzero sendmail exit status is reported as failure');
$largeBody = str_repeat('Synthetic large body. ', 32768);
companion_same(true, $sendmail()->set_config('wordwrap', false)->body($largeBody)->send(), 'Native transport writes a body larger than the pipe buffer completely');
$native = json_decode(file_get_contents($nativeCapture), true, 512, JSON_THROW_ON_ERROR);
companion_check(str_ends_with($native['message'], $largeBody), 'Local capture receives every byte of the large body');
companion_throws(EmailSendingFailedException::class, static fn() => $sendmail('close')->set_config('wordwrap', false)->body($largeBody)->send(), 'Early pipe closure is a transport failure even when child exits zero');
unlink($nativeCapture);
companion_throws(EmailValidationFailedException::class, static fn() => $sendmail()->return_path('sender@example.test -X/should-not-exist')->send(false), 'Sendmail argument injection is rejected without optional validation');
companion_same(false, is_file($nativeCapture), 'Rejected sendmail envelope never starts capture transport');

foreach (array(false, true) as $reject)
{
	$environment = getenv();
	$environment['FUEL_COMPANION_MAIL_REJECT'] = $reject ? '1' : '0';
	$log = APPPATH.'mail-worker-'.(int) $reject.'.log';
	$process = proc_open(array(PHP_BINARY, '-d', 'sendmail_path='.$captureCommand.' 0', __DIR__.'/native-mail.php'), array(0 => array('pipe', 'r'), 1 => array('file', $log, 'wb'), 2 => array('redirect', 1)), $pipes, APPPATH, $environment);
	companion_check(is_resource($process), 'Native mail worker starts');
	fclose($pipes[0]);
	companion_same(0, proc_close($process), 'Native mail worker passes: '.file_get_contents($log));
	if ($reject)
	{
		companion_same(false, is_file($nativeCapture), 'Rejected native mail envelope never starts capture transport');
	}
	else
	{
		$native = json_decode(file_get_contents($nativeCapture), true, 512, JSON_THROW_ON_ERROR);
		companion_same(array('-oi', '-f', 'bounce+tag@example.test'), $native['arguments'], 'PHP mail receives a single safe envelope sender argument');
		companion_check(str_contains($native['message'], 'Synthetic local mail'), 'PHP mail composes the synthetic body for capture');
		unlink($nativeCapture);
	}
}
companion_done(array('transport' => array('loopback capture-only SMTP', 'local native mail/sendmail capture'), 'mime' => array('text', 'html alternative', 'attachment', 'unicode subject', 'base64')));

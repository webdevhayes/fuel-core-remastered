<?php
/** One local capture-only SMTP conversation. Never relays or stores real mail. */
error_reporting(E_ALL);
set_error_handler(static function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});
[$script, $ready, $capture, $mode] = $argv;
$server = stream_socket_server('tcp://127.0.0.1:0', $number, $message);
if ( ! is_resource($server))
{
	throw new RuntimeException('Could not start local SMTP fixture.');
}
file_put_contents($ready.'.tmp', stream_socket_get_name($server, false));
rename($ready.'.tmp', $ready);
$client = stream_socket_accept($server, 10);
if ( ! is_resource($client))
{
	throw new RuntimeException('No client connected to local SMTP fixture.');
}
stream_set_timeout($client, 5);
fwrite($client, "220 localhost synthetic fixture\r\n");
$commands = array();
$data = '';
$receiving = false;
$authStep = null;
while (($line = fgets($client)) !== false)
{
	if ($receiving)
	{
		if ($line === ".\r\n")
		{
			$receiving = false;
			fwrite($client, "250 captured locally\r\n");
		}
		else
		{
			// RFC 5321 transparency: remove exactly one leading dot.
			$data .= str_starts_with($line, '.') ? substr($line, 1) : $line;
		}
		continue;
	}
	$command = rtrim($line, "\r\n");
	$commands[] = $command;
	if ($authStep === 'username')
	{
		$authStep = 'password';
		fwrite($client, "334 UGFzc3dvcmQ6\r\n");
		continue;
	}
	elseif ($authStep === 'password')
	{
		$authStep = null;
		// Deliberately echo synthetic input to test diagnostic redaction.
		fwrite($client, '535 rejected synthetic credential '.$command."\r\n");
		continue;
	}
	if (str_starts_with($command, 'EHLO ') or str_starts_with($command, 'HELO '))
	{
		fwrite($client, "250 localhost\r\n");
	}
	elseif ($command === 'HELP')
	{
		fwrite($client, "214 local capture fixture\r\n");
	}
	elseif ($command === 'AUTH LOGIN' and $mode === 'auth-reject')
	{
		$authStep = 'username';
		fwrite($client, "334 VXNlcm5hbWU6\r\n");
	}
	elseif (str_starts_with($command, 'MAIL FROM:'))
	{
		fwrite($client, "250 sender accepted\r\n");
	}
	elseif (str_starts_with($command, 'RCPT TO:'))
	{
		fwrite($client, $mode === 'reject' ? "550 synthetic recipient rejection\r\n" : "250 recipient accepted\r\n");
	}
	elseif ($command === 'DATA')
	{
		$receiving = true;
		fwrite($client, "354 send local fixture body\r\n");
		if ($mode === 'close-data')
		{
			break;
		}
	}
	elseif ($command === 'QUIT')
	{
		fwrite($client, "221 local fixture closing\r\n");
		break;
	}
	else
	{
		fwrite($client, "500 unsupported fixture command\r\n");
	}
}
fclose($client);
fclose($server);
file_put_contents($capture.'.tmp', json_encode(array('commands' => $commands, 'message' => $data), JSON_THROW_ON_ERROR));
rename($capture.'.tmp', $capture);

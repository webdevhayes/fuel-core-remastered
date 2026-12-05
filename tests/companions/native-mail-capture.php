<?php
/** Invoked as a local sendmail replacement; captures stdin and exits. */
[$script, $capture, $status] = array_slice($argv, 0, 3);
if ($status === 'close')
{
	fclose(STDIN);
	exit(0);
}
file_put_contents($capture, json_encode(array('arguments' => array_slice($argv, 3), 'message' => stream_get_contents(STDIN)), JSON_THROW_ON_ERROR));
exit((int) $status);

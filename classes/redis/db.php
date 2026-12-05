<?php
/**
 * Fuel is a fast, lightweight, community driven PHP 5.4+ framework.
 *
 * @package    Fuel
 * @version    1.9-dev
 * @author     Fuel Development Team
 * @license    MIT License
 * @copyright  2010-2026 Fuel Development Team
 * @link       https://fuelphp.com
 */

/**
 * This code is based on Redisent, a Redis interface for the modest.
 *
 * It has been modified to work with Fuel and to improve the code slightly.
 *
 * @author Justin Poliey <justin@getglue.com>
 * @copyright 2009-2012 Justin Poliey <justin@getglue.com>
 * @license http://www.opensource.org/licenses/ISC The ISC License
 */

namespace Fuel\Core;

class RedisException extends \FuelException {}

/**
 * Redisent, a Redis interface for the modest among us
 */
class Redis_Db
{
	/**
	 * Multiton pattern, keep track of all created instances
	 */
	protected static $instances = array();

	/**
	 * Get an instance of the Redis class
	 *
	 * @param   string  $name
	 * @return  mixed
	 * @throws  \RedisException
	 */
	public static function instance($name = 'default')
	{
		if ( ! array_key_exists($name, static::$instances))
		{
			// @deprecated since 1.4
			// call forge() if a new instance needs to be created, this should throw an error
			return static::forge($name);
		}

		return static::$instances[$name];
	}

	/**
	 * create an instance of the Redis class
	 *
	 * @param   string  $name
	 * @param   array   $config
	 * @return  mixed
	 * @throws  \RedisException
	 */
	public static function forge($name = 'default', $config = array())
	{
		empty(static::$instances) and \Config::load('db', true);

		if ( ! ($conf = \Config::get('db.redis.'.$name)))
		{
			throw new \RedisException('Invalid instance name given.');
		}
		$config = \Arr::merge($conf, $config);

		static::$instances[$name] = new static($config);

		return static::$instances[$name];
	}

	/**
	 * @var	resource
	 */
	protected $connection = false;

	/**
	 * Flag indicating whether or not commands are being pipelined
	 *
	 * @var	boolean
	 */
	protected $pipelined = false;

	/**
	 * The queue of commands to be sent to the Redis server
	 *
	 * @var	array
	 */
	protected $queue = array();

	/**
	 * Create a new Redis instance using the configuration values supplied
	 *
	 * @param   array  $config
	 * @throws  \RedisException
	 */
	public function  __construct(array $config = array())
	{
		empty($config['timeout']) and $config['timeout'] = ini_get("default_socket_timeout");

		$this->connection = @fsockopen($config['hostname'], $config['port'], $errno, $errstr, $config['timeout']);

		if ( ! $this->connection)
		{
			throw new \RedisException($errstr, $errno);
		}
		else
		{
			// execute the auth command if a password is present in config
			empty($config['password']) or $this->auth($config['password']);

			// Select database using zero-based numeric index
			empty($config['database']) or $this->select($config['database']);
		}
	}

	/**
	 * Close the open connection on class destruction
	 */
	public function  __destruct()
	{
		$this->connection and fclose($this->connection);
	}

	/**
	 * Returns the Redisent instance ready for pipelining.
	 *
	 * Redis commands can now be chained, and the array of the responses will be
	 * returned when {@link execute} is called.
	 * @see execute
	 *
	 */
	public function pipeline()
	{
		$this->pipelined = true;

		return $this;
	}

	/**
	 * Flushes the commands in the pipeline queue to Redis and returns the responses.
	 * @see pipeline
	 */
	public function execute()
	{
		// Detach the batch before I/O. A failed command must never be replayed
		// when a caller catches an exception and performs another operation.
		$commands = $this->queue;
		$pipelined = $this->pipelined;
		$this->queue = array();
		$this->pipelined = false;
		if ( ! is_resource($this->connection))
		{
			throw new \RedisException('Redis connection is closed; explicitly create a new connection.');
		}

		$responses = array();
		$server_error = null;
		try
		{
			foreach ($commands as $command)
			{
				for ($written = 0; $written < strlen($command); $written += $count)
				{
					$count = fwrite($this->connection, substr($command, $written));
					if ($count === false or $count <= 0)
					{
						throw new \RedisException('Failed to write entire command to stream');
					}
				}
			}
			foreach ($commands as $command)
			{
				// Server error replies are complete protocol values. Consume the
				// whole batch before reporting the first error, preserving framing.
				$response = $this->readResponse(true);
				$server_error ??= $this->response_error($response);
				$responses[] = $response;
			}
		}
		catch (\Throwable $error)
		{
			// An incomplete response or write leaves execution/result status
			// uncertain. Close it; reconnecting/replaying is a caller decision.
			fclose($this->connection);
			$this->connection = false;
			throw $error;
		}
		if ($server_error !== null)
		{
			throw $server_error;
		}
		return $pipelined ? $responses : ($responses[0] ?? null);
	}

	/** Find a server error after consuming the complete (possibly nested) reply. */
	protected function response_error($response)
	{
		if ($response instanceof \RedisException)
		{
			return $response;
		}
		if (is_array($response))
		{
			foreach ($response as $item)
			{
				if (($error = $this->response_error($item)) !== null)
				{
					return $error;
				}
			}
		}
		return null;
	}

	/**
	 * Alias for the redis PSUBSCRIBE command. It allows you to listen, and
	 * have the callback called for every response.
	 *
	 * @param   string    $pattern   pattern to subscribe to
	 * @param   callable  $callback  callback, to process the responses
	 * @throws  \RedisException  if writing the command failed
	 */
    public function psubscribe($pattern, $callback)
    {
        $args = array('PSUBSCRIBE', $pattern);

        $command = sprintf('*%d%s%s%s', 2, CRLF, implode(CRLF, array_map(function($arg) {
		return sprintf('$%d%s%s', strlen($arg), CRLF, $arg);
	}, $args)), CRLF);

        for ($written = 0; $written < strlen($command); $written += $fwrite)
        {
            $fwrite = fwrite($this->connection, substr($command, $written));
            if ($fwrite === false)
            {
                throw new \RedisException('Failed to write entire command to stream');
            }
        }

        while ( ! feof($this->connection))
        {
            try
            {
                $response = $this->readResponse();
                $callback($response);
            }
            catch(\RedisException $e)
            {
                \Log::warning($e->getMessage(), 'Redis_Db::readResponse');
            }
        }
    }

	/**
	 * @param   $name
	 * @param   $args
	 * @return  $this|array
	 * @throws  \RedisException
	 */
	public function __call($name, $args)
	{
		// build the Redis unified protocol command
		array_unshift($args, strtoupper($name));

		$command = '*' . count($args) . CRLF;
		foreach ($args as $arg) {
			$command .= '$' . strlen($arg) . CRLF . $arg . CRLF;
		}

		// add it to the pipeline queue
		$this->queue[] = $command;

		if ($this->pipelined)
		{
			return $this;
		}
		else
		{
			return $this->execute();
		}
	}

	/** Parse RESP numeric frames without accepting truncation or integer overflow. */
	protected function response_integer($value, $minimum)
	{
		if ( ! preg_match('/^([+-]?)([0-9]+)$/D', $value, $parts))
		{
			throw new \RedisException('Invalid Redis numeric response');
		}
		$digits = ltrim($parts[2], '0');
		$maximum = $parts[1] === '-' ? substr((string) PHP_INT_MIN, 1) : (string) PHP_INT_MAX;
		if (strlen($digits) > strlen($maximum)
			or (strlen($digits) === strlen($maximum) and strcmp($digits, $maximum) > 0))
		{
			throw new \RedisException('Redis numeric response exceeds the PHP integer range');
		}
		$result = (int) $value;
		if ($result < $minimum)
		{
			throw new \RedisException('Invalid negative Redis response size');
		}
		return $result;
	}

	protected function readResponse($return_errors = false)
	{
		//  parse the response based on the reply identifier
		$line = fgets($this->connection);
		if ($line === false or ! str_ends_with($line, CRLF))
		{
			throw new \RedisException('Failed to read a complete response from stream');
		}
		$reply = substr($line, 0, -2);

		switch (substr($reply, 0, 1))
		{
			// error reply
			case '-':
				$response = new \RedisException(substr($reply, 1));
				break;

			// inline reply
			case '+':
				$response = substr($reply, 1);
				if ($response === 'OK')
				{
					$response = true;
				}
				break;

			// bulk reply
			case '$':
				$response = null;
				$size = $this->response_integer(substr($reply, 1), -1);
				if ($size === -1)
				{
					break;
				}
				$response = '';
				$read = 0;
				if ($size > 0)
				{
					do
					{
						$block_size = ($size - $read) > 1024 ? 1024 : ($size - $read);
						$r = fread($this->connection, $block_size);
						if ($r === false or $r === '')
						{
							throw new \RedisException('Failed to read response from stream');
						}
						else
						{
							$read += strlen($r);
							$response .= $r;
						}
					}
					while ($read < $size);
				}

				$terminator = '';
				while (strlen($terminator) < 2)
				{
					$part = fread($this->connection, 2 - strlen($terminator));
					if ($part === false or $part === '')
					{
						throw new \RedisException('Failed to read response terminator from stream');
					}
					$terminator .= $part;
				}
				if ($terminator !== CRLF)
				{
					throw new \RedisException('Invalid Redis response terminator');
				}
				break;

			// multi-bulk reply
			case '*':
				$count = $this->response_integer(substr($reply, 1), -1);
				if ($count == '-1')
				{
					return null;
				}
				$response = array();
				for ($i = 0; $i < $count; $i++)
				{
					$response[] = $this->readResponse(true);
				}
				break;

			// integer reply
			case ':':
				$response = $this->response_integer(substr($reply, 1), PHP_INT_MIN);
				break;

			default:
				throw new \RedisException("Unknown response: {$reply}");
				break;
		}

		if ( ! $return_errors and ($error = $this->response_error($response)) !== null)
		{
			throw $error;
		}
		return $response;
	}

}

<?php
/** @license MIT */

namespace Fuel\Core;

/** PSR-3 logger preserving Fuel thresholds and Monolog's structured context. */
class Psr_Logger extends \Psr\Log\AbstractLogger
{
	protected $logger;
	protected const LEVELS = array(
		'debug' => 100, 'info' => 200, 'notice' => 250, 'warning' => 300,
		'error' => 400, 'critical' => 500, 'alert' => 550, 'emergency' => 600,
	);

	public function __construct($channel = null, ?\Psr\Log\LoggerInterface $logger = null)
	{
		$logger = $logger ?? \Log::instance();
		if ($channel !== null)
		{
			if ( ! is_string($channel) or $channel === '' or preg_match('/[\x00-\x1f\x7f]/', $channel))
			{
				throw new \Psr\Log\InvalidArgumentException('A log channel must be a non-empty string without control characters.');
			}
			if ( ! $logger instanceof \Monolog\Logger)
			{
				throw new \Psr\Log\InvalidArgumentException('Named channels require a Monolog logger.');
			}
			$logger = $logger->withName($channel);
		}
		$this->logger = $logger;
	}

	// Untyped parameters remain compatible with psr/log 1, 2 and 3. The
	// abstract logger supplies the eight level-specific forwarding methods.
	public function log($level, $message, array $context = array()): void
	{
		if ( ! is_string($level) or ! isset(static::LEVELS[$level]))
		{
			throw new \Psr\Log\InvalidArgumentException('Unknown PSR log level.');
		}
		if ( ! is_string($message) and ! $message instanceof \Stringable)
		{
			throw new \TypeError('Log messages must be strings or Stringable objects.');
		}
		// Filtering must not initialize Fuel's file sink when the caller supplied
		// a different PSR backend. These numeric threshold semantics match Log.
		$threshold = \Config::get('log_threshold', \Fuel::L_NONE);
		$enabled = $threshold != \Fuel::L_NONE &&
			(is_array($threshold) ? in_array(static::LEVELS[$level], $threshold) : static::LEVELS[$level] >= $threshold);
		if ($enabled)
		{
			$this->logger->log($level, (string) $message, $context);
		}
	}
}

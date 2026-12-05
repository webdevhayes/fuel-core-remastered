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

namespace Fuel\Core;

abstract class HttpException extends \FuelException
{
	/**
	 * Must return a response object for the handle method
	 *
	 * @return  Response
	 */
	abstract protected function response();

	/** Expose a response without changing protected application override contracts. */
	public function to_response()
	{
		return $this->response();
	}

	/**
	 * When this type of exception isn't caught this method is called by
	 * Errorhandler::exception_handler() to deal with the problem.
	 */
	public function handle()
	{
		if (\Fuel::$is_cli)
		{
			$status = \Http_Problem::status($this);
			\Cli::error('HTTP '.$status.' '.\Response::$statuses[$status].($this->getMessage() === '' ? '' : ': '.$this->getMessage()));
			exit(1);
		}
		// get the exception response
		$response = $this->to_response();
		if ($response->get_header('Content-Type') === 'application/problem+json')
		{
			while (ob_get_level() > 0)
			{
				if ( ! ob_end_clean()) break;
			}
		}

		// send the response out
		$response->send(true);
	}
}

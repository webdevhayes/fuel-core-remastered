<?php
/**
 * Opt-in RFC 9457 problem responses.
 * @package Fuel
 * @license MIT
 * @copyright 2010-2026 Fuel Development Team
 */

namespace Fuel\Core;

class Http_Problem
{
	/** Built-in exception status; arbitrary exception codes are not HTTP status. */
	public static function status(\Throwable $error)
	{
		if ($error instanceof \HttpBadRequestException) return 400;
		if ($error instanceof \HttpNoAccessException) return 403;
		if ($error instanceof \HttpNotFoundException) return 404;
		return 500;
	}

	/** Automatic rendering is disabled unless explicitly configured, never CLI. */
	public static function should_render($accept = null)
	{
		if (\Fuel::$is_cli or \Config::get('errors.problem_details.enabled', false) !== true) return false;
		$accept ??= \Input::server('HTTP_ACCEPT', '');
		return static::accepts($accept, \Config::get('errors.problem_details.allow_wildcards', false) === true);
	}

	/**
	 * Require an explicit JSON media range by default and honor q=0 and an
	 * explicit preference for HTML. A wildcard-only browser request is opt-in.
	 */
	public static function accepts($accept, $allow_wildcards = false)
	{
		if ( ! is_string($accept)) return false;
		if (trim($accept) === '') return $allow_wildcards;
		$ranges = array();
		foreach (explode(',', $accept) as $range)
		{
			$parts = explode(';', strtolower(trim($range)));
			$media = trim(array_shift($parts));
			$q = 1.0;
			foreach ($parts as $parameter)
			{
				$parameter = trim($parameter);
				if (str_starts_with($parameter, 'q='))
				{
					$value = substr($parameter, 2);
					$q = preg_match('/^(?:0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?)$/D', $value) ? (float) $value : 0.0;
				}
			}
			// A contradictory duplicate zero is treated as an explicit rejection.
			$ranges[$media] = isset($ranges[$media]) ? min($ranges[$media], $q) : $q;
		}
		if (array_key_exists('application/problem+json', $ranges))
		{
			$problem = $ranges['application/problem+json'];
		}
		elseif (array_key_exists('application/json', $ranges))
		{
			$problem = $ranges['application/json'];
		}
		elseif ($allow_wildcards)
		{
			$problem = $ranges['application/*'] ?? $ranges['*/*'] ?? 0.0;
		}
		else
		{
			return false;
		}
		$html = $ranges['text/html'] ?? $ranges['text/*'] ?? $ranges['*/*'] ?? 0.0;
		return $problem > 0 && $problem >= $html;
	}

	/**
	 * Construct a problem with explicitly supplied, public-safe members.
	 * Automatic exception handlers pass no exception messages, paths or traces.
	 */
	public static function response($status, array $members = array())
	{
		if ( ! is_int($status) or $status < 400 or $status > 599 or ! isset(\Response::$statuses[$status]))
		{
			throw new \InvalidArgumentException('A problem response requires a supported HTTP error status.');
		}
		if (isset($members['status']) and $members['status'] !== $status)
		{
			throw new \InvalidArgumentException('Problem status must match the HTTP response status.');
		}
		$data = array('type' => 'about:blank', 'title' => \Response::$statuses[$status], 'status' => $status);
		foreach ($members as $name => $value)
		{
			if ( ! is_string($name) or $name === '') throw new \InvalidArgumentException('Problem members must have string names.');
			if (in_array($name, array('type', 'title', 'detail', 'instance'), true) and ! is_string($value))
			{
				throw new \InvalidArgumentException('Problem '.$name.' must be a string.');
			}
			if (in_array($name, array('type', 'instance'), true) and ($value === '' or preg_match('/[\x00-\x20\x7f]/', $value)))
			{
				throw new \InvalidArgumentException('Problem URI references cannot be empty or contain whitespace/control characters.');
			}
			$data[$name] = $value;
		}
		$data['status'] = $status;
		return new \Response(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $status, array(
			'Content-Type' => 'application/problem+json',
			'Vary' => 'Accept',
			'Cache-Control' => 'no-store',
			'X-Content-Type-Options' => 'nosniff',
		));
	}
}

<?php
/**
 * Component migration namespaces without initializing the migration database.
 * @package Fuel
 * @license MIT
 * @copyright 2010-2026 Fuel Development Team
 */

namespace Fuel\Core;

class Migrate_Namespace
{
	public static function _init()
	{
		\Config::load('migrations', true);
	}

	/** Return the preferred namespace, without a leading/trailing backslash. */
	public static function for_component($name = 'default', $type = 'app')
	{
		if ( ! in_array($type, array('app', 'module', 'package'), true)
			or ! is_string($name) or $name === ''
			or ! preg_match('~^[A-Za-z0-9_][A-Za-z0-9_./-]*$~D', $name)
			or in_array('..', explode('/', $name), true) or in_array('.', explode('/', $name), true))
		{
			throw new \InvalidArgumentException('A migration component requires an app/module/package type and a valid component name.');
		}
		$overrides = \Config::get('migrations.namespaces', array());
		if ( ! is_array($overrides))
		{
			throw new \InvalidArgumentException('Migration namespace overrides must be an array.');
		}
		$namespace = $overrides[$type][$name] ?? null;
		if ($namespace === null)
		{
			// The complete byte encoding avoids hyphen/underscore/case collisions.
			$label = ucfirst(preg_replace('/[^A-Za-z0-9_]/', '_', $name));
			$component = $type === 'app' && $name === 'default' ? 'DefaultApp' : 'Component_'.$label.'_'.bin2hex($name);
			return 'Fuel\\Migrations\\'.ucfirst($type).'\\'.$component;
		}
		if ( ! is_string($namespace))
		{
			throw new \InvalidArgumentException('A configured migration namespace must be a string.');
		}
		$namespace = trim($namespace, '\\');
		if ( ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D', $namespace))
		{
			throw new \InvalidArgumentException('A configured migration namespace must contain valid PHP namespace segments.');
		}
		try
		{
			token_get_all('<?php namespace '.$namespace.';', TOKEN_PARSE);
		}
		catch (\ParseError $error)
		{
			throw new \InvalidArgumentException('A configured migration namespace is not valid PHP.', 0, $error);
		}
		return $namespace;
	}
}

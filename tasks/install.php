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

namespace Fuel\Tasks;

/**
 * Install task
 *
 * Prepare required application directories without changing deployment-owned
 * permissions. This can be extended in app/tasks for application-specific setup.
 *
 * @package		Fuel
 * @version		1.0
 * @author		Phil Sturgeon
 */

class Install
{
	/** Required directories mapped to whether installation needs write access. */
	protected static function required_paths()
	{
		return array(
			APPPATH.'cache' => true,
			APPPATH.'logs' => true,
			APPPATH.'tmp' => true,
			APPPATH.'config' => false,
		);
	}

	public static function run()
	{
		foreach (static::required_paths() as $path => $write_required)
		{
			$created = false;
			clearstatcache(true, $path);
			if ( ! is_dir($path))
			{
				if (file_exists($path) or is_link($path))
				{
					throw new \FuelException('Cannot prepare application path '.$path.': it is not a directory. Check the deployment layout; existing files and links are not replaced.');
				}
				// Respect umask and existing parent ownership/ACLs. Never recurse
				// into arbitrary ancestors or chmod a configured deployment path.
				$created = @mkdir($path, 0750);
				clearstatcache(true, $path);
				if ( ! $created and ! is_dir($path))
				{
					throw new \FuelException('Cannot create application directory '.$path.'. Ensure its parent exists and check owner/group permissions for the CLI user.');
				}
			}

			if ( ! is_readable($path) or ($write_required and ! is_writable($path)) or (PHP_OS_FAMILY !== 'Windows' and ! is_executable($path)))
			{
				$access = $write_required ? 'read, write and traverse' : 'read and traverse';
				throw new \FuelException('Application directory '.$path.' requires '.$access.' access for the CLI user. Check owner/group permissions explicitly and provide the required access for the PHP worker user too; existing modes have not been changed.');
			}
			\Cli::write("\t".'Ready: '.$path.($created ? ' (created with mode 0750, subject to umask)' : ' (existing permissions preserved)'), 'green');
		}
	}
}

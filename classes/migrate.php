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

/**
 * Migrate Class
 *
 * @package		Fuel
 * @category	Migrations
 * @link		http://docs.fuelphp.com/classes/migrate.html
 */
class Migrate
{
	/**
	 * @var	array	current migrations registered in the database
	 */
	protected static $migrations = array();

	/**
	 * @var	string	migration classes namespace prefix
	 */
	protected static $prefix = 'Fuel\\Migrations\\';

	/** Hashes of migration definitions already included by this process. */
	protected static $loaded_migrations = array();

	/**
	 * @var	string	name of the migration table
	 */
	protected static $table = 'migration';

	/**
	 * @var string  database connection group
	 */
	protected static $connection = null;

	/**
	 * @var	array	migration table schema
	 */
	protected static $table_definition = array(
		'id' => array('type' => 'int', 'auto_increment' => true),
		'type' => array('type' => 'varchar', 'constraint' => 25),
		'name' => array('type' => 'varchar', 'constraint' => 50),
		'migration' => array('type' => 'varchar', 'constraint' => 100, 'null' => false, 'default' => ''),
	);

	/**
	 * loads in the migrations config file, checks to see if the migrations
	 * table is set in the database (if not, create it), and reads in all of
	 * the versions from the DB.
	 *
	 * @return  void
	 */
	public static function _init()
	{
		logger(\Fuel::L_DEBUG, 'Migrate class initialized');

		// load the migrations config
		\Config::load('migrations', true);

		// set the name of the table containing the installed migrations
		static::$table = \Config::get('migrations.table', static::$table);

		// set the name of the connection group to use
		static::$connection = \Config::get('migrations.connection', static::$connection);

		// installs or upgrades the migration table to the current schema
		static::table_version_check();

		static::$migrations = array();

		//get all installed migrations from db
		$migrations = \DB::select()
			->from(static::$table)
			->order_by('type', 'ASC')
			->order_by('name', 'ASC')
			->order_by('migration', 'ASC')
			->execute(\DB::instance(static::$connection))
			->as_array();

		foreach($migrations as $migration)
		{
			// convert the db migrations to match the config file structure
			isset(static::$migrations[$migration['type']]) or static::$migrations[$migration['type']] = array();
			static::$migrations[$migration['type']][$migration['name']][] = $migration['migration'];

			// make sure we have this in the config too
			$config = static::config_versions($migration['name'], $migration['type']);
			if ( ! in_array($migration['migration'], $config))
			{
				$config[] = $migration['migration'];
			}
			static::sort_migrations($config);
			static::set_config_versions($migration['name'], $migration['type'], $config);
		}
		foreach (static::$migrations as &$components)
		{
			foreach ($components as &$history) static::sort_migrations($history);
		}
		unset($components, $history);
		// Config may also name unapplied target versions. Normalize those lists
		// without treating lexical SQL order or padding as numeric order.
		$config = \Config::get('migrations');
		foreach (($config['version'] ?? array()) as $type => $components)
		{
			if ( ! is_array($components)) continue;
			foreach ($components as $name => $versions)
			{
				if ( ! is_array($versions) or count(array_filter($versions, 'is_array'))) continue;
				static::sort_migrations($versions);
				static::set_config_versions($name, $type, $versions);
			}
		}
		// write the updated config
		\Config::save(\Fuel::$env.DS.'migrations', 'migrations');
	}

	/**
	 * migrate to a specific version, range of versions, or all
	 *
	 * @param	mixed	$version	version to migrate to (up or down!)
	 * @param	string  $name		name of the package, module or app
	 * @param	string  $type		type of migration (package, module or app)
	 * @param	bool	$all		if true, also run out-of-sequence migrations
	 *
	 * @throws	\UnexpectedValueException
	 * @return	array
	 */
	public static function version($version = null, $name = 'default', $type = 'app', $all = false)
	{
		// get the current version from the config
		$all or $current = static::config_versions($name, $type);

		// any migrations defined?
		if ( ! empty($current))
		{
			// get the timestamp of the last installed migration
			if (preg_match('/^(.*?)_(.*)$/', end($current), $match))
			{
				// determine the direction
				$direction = ($version === null or static::compare_versions(static::normalise_version($match[1]), static::normalise_version($version)) < 0) ? 'up' : 'down';

				// fetch the migrations
				if ($direction == 'up')
				{
					$migrations = static::find_migrations($name, $type, $match[1], $version);
				}
				else
				{
					$migrations = static::find_migrations($name, $type, $version, $match[1], $direction);

					// we're going down, so reverse the order of mygrations
					$migrations = array_reverse($migrations, true);
				}

				// run migrations from current version to given version
				return static::run($migrations, $name, $type, $direction);
			}
			else
			{
				throw new \UnexpectedValueException('Could not determine a valid version from '.end($current).'.');
			}
		}

		// run migrations from the beginning to given version
		return static::run(static::find_migrations($name, $type, null, $version), $name, $type, 'up');
	}

	/**
	 * migrate to a latest version
	 *
	 * @param	string	$name	name of the package, module or app
	 * @param	string	$type	type of migration (package, module or app)
	 * @param	bool	$all	if true, also run out-of-sequence migrations
	 *
	 * @return	array
	 */
	public static function latest($name = 'default', $type = 'app', $all = false)
	{
		// equivalent to from current version (or all) to latest
		return static::version(null, $name, $type, $all);
	}

	/**
	 * migrate to the version defined in the config file
	 *
	 * @param   string	$name	name of the package, module or app
	 * @param   string	$type	type of migration (package, module or app)
	 *
	 * @return	array
	 */
	public static function current($name = 'default', $type = 'app')
	{
		// get the current version from the config
		$current = static::config_versions($name, $type);

		// any migrations defined?
		if ( ! empty($current))
		{
			// get the timestamp of the last installed migration
			if (preg_match('/^(.*?)_(.*)$/', end($current), $match))
			{
				// run migrations from start to current version
				return static::run(static::find_migrations($name, $type, null, $match[1]), $name, $type, 'up');
			}
		}

		// nothing to migrate
		return array();
	}

	/**
	 * migrate up to the next version
	 *
	 * @param	mixed	$version	version to migrate up to
	 * @param	string  $name		name of the package, module or app
	 * @param	string  $type		type of migration (package, module or app)
	 *
	 * @return	array
	 */
	public static function up($version = null, $name = 'default', $type = 'app')
	{
		// get the current version info from the config
		$current = static::config_versions($name, $type);

		// get the last migration installed
		$current = empty($current) ? null : end($current);

		// get the available migrations after the current one
		$migrations = static::find_migrations($name, $type, $current, $version);

		// found any?
		if ( ! empty($migrations))
		{
			// if no version was given, only install the next migration
			is_null($version) and $migrations = array(reset($migrations));

			// install migrations found
			return static::run($migrations, $name, $type, 'up');
		}

		// nothing to migrate
		return array();
	}

	/**
	 * migrate down to the previous version
	 *
	 * @param	mixed	$version	version to migrate down to
	 * @param	string	$name		name of the package, module or app
	 * @param	string	$type		type of migration (package, module or app)
	 *
	 * @return	array
	 */
	public static function down($version = null, $name = 'default', $type = 'app')
	{
		// get the current version info from the config
		$current = static::config_versions($name, $type);

		// any migrations defined?
		if ( ! empty($current))
		{
			// get the last entry
			$current = end($current);

			// get the available migrations before the last current one
			$migrations = static::find_migrations($name, $type, $version, $current, 'down');

			// found any?
			if ( ! empty($migrations))
			{
				// if no version was given, only revert the last migration
				if (is_null($version))
				{
					$migrations = array_slice($migrations, -1, 1, true);
				}
				else
				{
					// we're going down, so reverse the order of migrations
					$migrations = array_reverse($migrations, true);
				}

				// revert the installed migrations
				return static::run($migrations, $name, $type, 'down');
			}
		}

		// nothing to migrate
		return array();
	}

	/**
	 * check if a given migration has run
	 *
	 * @param	string      $type		type of migration (package, module or app)
	 * @param	string      $name		name of the package, module or app
	 * @param   string|int	$seq		optional mingration number
	 */
	public static function has($type, $name, $seq = null)
	{
		// check for type first
		if ( ! array_key_exists($type, static::$migrations))
		{
			return false;
		}

		// check for name next
		if ( ! array_key_exists($name, static::$migrations[$type]))
		{
			return false;
		}

		// need to check a specific migration?
		if ( ! is_null($seq))
		{
			is_numeric($seq) and $seq = (int) $seq;
			if ( ! array_key_exists($seq, static::$migrations[$type][$name]))
			{
				return false;
			}
		}

		// yup, has already run
		return true;
	}

	/**
	 * run the action migrations found
	 *
	 * @param	array	$migrations	list of files to migrate
	 * @param	string  $name		name of the package, module or app
	 * @param	string  $type		type of migration (package, module or app)
	 * @param	string  $method		method to call on the migration
	 *
	 * @return	array
	 */
	protected static function run($migrations, $name, $type, $method = 'up')
	{
		if ( ! in_array($method, array('up', 'down'), true))
		{
			throw new \InvalidArgumentException('A migration direction must be up or down.');
		}
		if (empty($migrations)) return array();
		$previous_connection = \DBUtil::get_connection();
		$flag = \Config::get('migrations.flag');
		$created_flag = false;
		$done = array();
		try
		{
			if ($flag and ! file_exists($flag))
			{
				$handle = @fopen($flag, 'x');
				if ($handle === false)
				{
					throw new \FuelException('Could not create the in-migration flag.');
				}
				fclose($handle);
				$created_flag = true;
			}
			\DBUtil::set_connection(static::$connection);
			if ($type === 'package') \Package::load($name);
			if ($type === 'module') \Module::load($name);

			// Include and validate the whole selected batch before its first up/down.
			foreach ($migrations as $migration)
			{
				if ( ! is_file($migration['path']) or hash_file('sha256', $migration['path']) !== $migration['hash'])
				{
					throw new \FuelException('Migration source changed after preflight: '.$migration['path']);
				}
				static::assert_declarations_available($migration['declarations'], $migration['path']);
				include_once $migration['path'];
				static::$loaded_migrations[$migration['path']] = $migration['hash'];
				$class = $migration['class'];
				if ( ! class_exists($class, false))
				{
					throw new \FuelException('Migration did not declare its expected class: '.$class);
				}
				$reflection = new \ReflectionClass($class);
				if ( ! $reflection->isInstantiable() or ($reflection->getConstructor() and $reflection->getConstructor()->getNumberOfRequiredParameters() > 0))
				{
					throw new \FuelException('Migration must be instantiable without constructor arguments: '.$class);
				}
				foreach (array('up', 'down', 'before', 'after') as $action)
				{
					if ( ! $reflection->hasMethod($action))
					{
						if ($action === 'before' or $action === 'after') continue;
						throw new \FuelException('Migration must declare public '.$action.'(): '.$class);
					}
					$call = $reflection->getMethod($action);
					if ( ! $call->isPublic() or $call->getNumberOfRequiredParameters() > 0)
					{
						throw new \FuelException('Migration action must be public and require no arguments: '.$class.'::'.$action);
					}
				}
			}

			foreach ($migrations as $ver => $migration)
			{
				logger(\Fuel::L_INFO, 'Migrating to version: '.$ver);
				if (static::_run($migration['class'], $method) === false)
				{
					logger(\Fuel::L_INFO, 'Skipped migration to '.$ver.'.');
					$done[] = false;
					return $done;
				}
				$file = basename($migration['path'], '.php');
				$method === 'up' ? static::write_install($name, $type, $file) : static::write_revert($name, $type, $file);
				$done[] = $file;
			}
			empty($done) or logger(\Fuel::L_INFO, 'Migrated to '.$ver.' successfully.');
			return $done;
		}
		finally
		{
			\DBUtil::set_connection($previous_connection);
			// A pre-existing maintenance flag belongs to its creator, not this run.
			if ($created_flag and file_exists($flag) and ! @unlink($flag))
			{
				throw new \FuelException('Could not remove the in-migration flag.');
			}
		}
	}

	/**
	 * add an installed migration to the database
	 *
	 * @param	string	$name	name of the package, module or app
	 * @param	string	$type	type of migration (package, module or app)
	 * @param	string	$file	name of the migration file just run
	 *
	 * @return	void
	 */
	protected static function write_install($name, $type, $file)
	{
		// add the migration just run
		\DB::insert(static::$table)->set(array(
			'name' => $name,
			'type' => $type,
			'migration' => $file,
		))->execute(\DB::instance(static::$connection));

		// add the file to the list of run migrations
		static::$migrations[$type][$name][] = $file;

		// make sure the migrations are in the correct order
		static::sort_migrations(static::$migrations[$type][$name]);

		// and save the update to the environment config file
		static::set_config_versions($name, $type, static::$migrations[$type][$name]);
		\Config::save(\Fuel::$env.DS.'migrations', 'migrations');
	}

	/**
	 * remove a reverted migration from the database
	 *
	 * @param	string	$name	name of the package, module or app
	 * @param	string	$type	type of migration (package, module or app)
	 * @param	string	$file	name of the migration file just run
	 *
	 * @return	void
	 */
	protected static function write_revert($name, $type, $file)
	{
		// remove the migration just run
		\DB::delete(static::$table)
			->where('name', $name)
			->where('type', $type)
			->where('migration', $file)
		->execute(\DB::instance(static::$connection));

		// remove the file from the list of run migrations
		if (($key = array_search($file, static::$migrations[$type][$name])) !== false)
		{
			unset(static::$migrations[$type][$name][$key]);
		}

		// make sure the migrations are in the correct order
		static::sort_migrations(static::$migrations[$type][$name]);

		// and save the update to the config file
		static::set_config_versions($name, $type, static::$migrations[$type][$name]);
		\Config::save(\Fuel::$env.DS.'migrations', 'migrations');
	}

	/**
	 * migrate down to the previous version
	 *
	 * @param	string	$name		name of the package, module or app
	 * @param	string  $type		type of migration (package, module or app)
	 * @param	mixed	$start		version to start migrations from, or null to start at the beginning
	 * @param	mixed	$end		version to end migrations by, or null to migrate to the end
	 * @param	string	$direction
	 *
	 * @return	array
	 * @throws	\FuelException
	 */
	protected static function find_migrations($name, $type, $start = null, $end = null, $direction = 'up')
	{
		$components = static::preflight(array(array('name' => $name, 'type' => $type)));
		$files = $components[$type.':'.$name];
		$current = static::$migrations[$type][$name] ?? array();
		$start = $start === null ? null : static::normalise_version($start);
		$end = $end === null ? null : static::normalise_version($end);
		$migrations = array();
		foreach ($files as $version => $migration)
		{
			if (($start === null or static::compare_versions($version, $start) > 0)
				and ($end === null or static::compare_versions($version, $end) <= 0))
			{
				$installed = in_array(basename($migration['path'], '.php'), $current, true);
				if (($direction === 'up' and ! $installed) or ($direction === 'down' and $installed))
				{
					$migrations[$version] = $migration;
				}
			}
		}
		return $migrations;
	}

	/** Preferred namespace; generators should use Migrate_Namespace directly. */
	public static function namespace_for($name = 'default', $type = 'app')
	{
		return \Migrate_Namespace::for_component($name, $type);
	}

	/**
	 * Validate all selected components together before including any migration.
	 * Each entry is array('name' => 'blog', 'type' => 'module'). No up/down runs.
	 * History identities remain type/name/filename, independent of PHP namespaces.
	 */
	public static function preflight(array $components)
	{
		$result = array();
		$declarations = array();
		foreach ($components as $component)
		{
			if ( ! is_array($component) or ! isset($component['name'], $component['type']))
			{
				throw new \InvalidArgumentException('A migration component must contain name and type.');
			}
			$name = $component['name']; $type = $component['type'];
			$namespace = static::namespace_for($name, $type);
			$key = $type.':'.$name;
			if (isset($result[$key])) continue;
			$find = '_find_'.$type;
			$result[$key] = array();
			foreach (static::$find($name) as $file)
			{
				$path = realpath($file);
				if ($path === false or ! is_file($path) or ! is_readable($path))
				{
					throw new \FuelException('Migration source is unavailable: '.$file);
				}
				if ( ! preg_match('/^([0-9]+)_([A-Za-z_][A-Za-z0-9_]*)\.php$/D', basename($path), $match))
				{
					throw new \FuelException('Invalid migration filename: '.$path);
				}
				$version = static::normalise_version($match[1]);
				if (isset($result[$key][$version]))
				{
					throw new \FuelException('Duplicate migration version '.$version.' in '.$key.': '.$result[$key][$version]['path'].' and '.$path);
				}
				$source = file_get_contents($path);
				if ($source === false) throw new \FuelException('Could not read migration source: '.$path);
				$hash = hash('sha256', $source);
				if (isset(static::$loaded_migrations[$path]) and static::$loaded_migrations[$path] !== $hash)
				{
					throw new \FuelException('An already loaded migration changed; start a fresh process: '.$path);
				}
				$classes = static::migration_declarations($source, $path);
				$short = ucfirst(strtolower($match[2]));
				$preferred = $namespace.'\\'.$short;
				$legacy = static::$prefix.$short;
				$class = isset($classes[strtolower($preferred)]) ? $classes[strtolower($preferred)]
					: ($classes[strtolower($legacy)] ?? null);
				if ($class === null)
				{
					throw new \FuelException('Migration '.$path.' must declare '.$preferred.' or legacy '.$legacy);
				}
				foreach ($classes as $identity => $declared)
				{
					if (isset($declarations[$identity]) and $declarations[$identity] !== $path)
					{
						throw new \FuelException('Duplicate migration declaration '.$declared.' in '.$declarations[$identity].' and '.$path.'; use component namespaces.');
					}
					$declarations[$identity] = $path;
					static::assert_declarations_available(array($declared), $path);
				}
				$result[$key][$version] = array('path' => $path, 'class' => $class, 'hash' => $hash, 'declarations' => array_values($classes));
			}
			uksort($result[$key], array(static::class, 'compare_versions'));
		}
		return $result;
	}

	/** Check again after package/module loading as well as during preflight. */
	protected static function assert_declarations_available(array $classes, $path)
	{
		foreach ($classes as $declared)
		{
			if (class_exists($declared, false) or interface_exists($declared, false) or trait_exists($declared, false))
			{
				$loaded = (new \ReflectionClass($declared))->getFileName();
				if ($loaded === false or realpath($loaded) !== $path)
				{
					throw new \FuelException('Migration declaration '.$declared.' is already loaded from another file; use component namespaces.');
				}
			}
		}
	}

	protected static function normalise_version($version)
	{
		if ( ! is_int($version) and ! is_string($version))
		{
			throw new \InvalidArgumentException('Migration versions must be decimal integers or migration filenames.');
		}
		if ( ! preg_match('/^([0-9]+)(?:_.*)?$/D', (string) $version, $match))
		{
			throw new \InvalidArgumentException('Invalid migration version: '.$version);
		}
		return ltrim($match[1], '0') ?: '0';
	}

	protected static function compare_versions($left, $right)
	{
		$left = (string) $left; $right = (string) $right;
		return strlen($left) <=> strlen($right) ?: strcmp($left, $right);
	}

	/** Keep original history filenames, ordered by their decimal version. */
	protected static function sort_migrations(array &$migrations)
	{
		usort($migrations, function ($left, $right)
		{
			return static::compare_versions(static::normalise_version($left), static::normalise_version($right))
				?: strcmp($left, $right);
		});
	}

	/** Component names are literal keys, including package-directory periods. */
	protected static function config_versions($name, $type)
	{
		$config = \Config::get('migrations', array());
		$versions = $config['version'][$type][$name] ?? array();
		if ( ! is_array($versions)) return array();
		static::sort_migrations($versions);
		return $versions;
	}

	protected static function set_config_versions($name, $type, array $versions)
	{
		$config = \Config::get('migrations', array());
		$history = $config['version'] ?? array();
		$history[$type][$name] = $versions;
		\Config::set('migrations.version', $history);
	}

	/** Tokenization finds named declarations without executing trusted source files. */
	protected static function migration_declarations($source, $path)
	{
		try { $tokens = token_get_all($source, TOKEN_PARSE); }
		catch (\ParseError $error) { throw new \FuelException('Invalid migration PHP: '.$path, 0, $error); }
		$namespace = ''; $namespace_depth = 0; $depth = 0; $previous = null;
		$declarations = array();
		$ignored = array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT);
		for ($i = 0, $count = count($tokens); $i < $count; $i++)
		{
			$token = $tokens[$i];
			if (is_array($token) and in_array($token[0], $ignored, true)) continue;
			if (is_array($token) and in_array($token[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true)) { $depth++; $previous = $token[0]; continue; }
			if ($token === '{') { $depth++; $previous = $token; continue; }
			if ($token === '}')
			{
				$depth--;
				if ($namespace_depth > $depth) { $namespace = ''; $namespace_depth = 0; }
				$previous = $token; continue;
			}
			if (is_array($token) and $token[0] === T_NAMESPACE)
			{
				$namespace = '';
				while (++$i < $count and $tokens[$i] !== ';' and $tokens[$i] !== '{')
				{
					if (is_array($tokens[$i]) and ! in_array($tokens[$i][0], $ignored, true)) $namespace .= $tokens[$i][1];
				}
				if ($tokens[$i] === '{') $depth++;
				$namespace_depth = $depth;
				$previous = T_NAMESPACE; continue;
			}
			if (is_array($token) and in_array($token[0], array(T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM), true)
				and $previous !== T_DOUBLE_COLON and $previous !== T_NEW)
			{
				$j = $i + 1;
				while ($j < $count and is_array($tokens[$j]) and in_array($tokens[$j][0], $ignored, true)) $j++;
				if ($j < $count and is_array($tokens[$j]) and $tokens[$j][0] === T_STRING)
				{
					if ($depth !== $namespace_depth) throw new \FuelException('Migration declarations must be top-level: '.$path);
					$name = ($namespace === '' ? '' : $namespace.'\\').$tokens[$j][1];
					$identity = strtolower($name);
					if (isset($declarations[$identity])) throw new \FuelException('Duplicate declaration in migration: '.$name);
					$declarations[$identity] = $name;
				}
			}
			$previous = is_array($token) ? $token[0] : $token;
		}
		return $declarations;
	}

	/**
	 * run the actual migration, and it's before and after methods if present
	 *
	 */
	protected static function _run($class, $method)
	{
		// create an instance of the migration class
		$class = new $class;

		// if it has a before method, call that first
		if (method_exists($class, 'before'))
		{
			if (false === call_user_func(array($class, 'before')))
			{
				return false;
			}
		}

		// run the actual migration
		$result = call_user_func(array($class, $method));

		// if it has a after method, call that if the migration has run
		if ($result !== false and method_exists($class, 'after'))
		{
			if (false === call_user_func(array($class, 'after')))
			{
				// revert the migration
				logger(\Fuel::L_INFO, 'Migration is reverted due to failure of the after method.');

				if ($method == 'up')
				{
					call_user_func(array($class, 'down'));
				}
				else
				{
					call_user_func(array($class, 'up'));
				}
				return false;
			}
		}

		return $result;
	}

	/**
	 * finds migrations for the given app
	 *
	 * @param	string	$name	name of the app (not used at the moment)
	 *
	 * @return	array
	 */
	protected static function _find_app($name = null)
	{
		$found = array();

		foreach(new \GlobIterator(APPPATH.\Config::get('migrations.folder').'*_*.php') as $file)
		{
			$found[] = $file->getPathname();
		}

		return $found;
	}

	/**
	 * finds migrations for the given module (or all if name is not given)
	 *
	 * @param	string	$name	name of the module
	 *
	 * @return	array
	 */
	protected static function _find_module($name = null)
	{
		is_null($name) and $name = '*';

		$files = array();

		foreach (\Config::get('module_paths') as $m)
		{
			foreach(new \GlobIterator($m.$name.DS.\Config::get('migrations.folder').'*_*.php') as $file)
			{
				$files[] = $file->getPathname();
			}

			// if we were looking for a specific module, bail out when we've found it
			if ($name !== '*' and ! empty($files))
			{
				break;
			}
		}

		return $files;
	}

	/**
	 * finds migrations for the given package (or all if name is not given)
	 *
	 * @param	string	$name	name of the package
	 *
	 * @return	array
	 */
	protected static function _find_package($name = null)
	{
		is_null($name) and $name = '*';

		$files = array();

		// find a package
		foreach (\Config::get('package_paths', array(PKGPATH)) as $p)
		{
			foreach(new \GlobIterator($p.$name.DS.\Config::get('migrations.folder').'*_*.php') as $file)
			{
				$files[] = $file->getPathname();
			}

			// if we were looking for a specific package, bail out when we've found it
			if ($name !== '*' and ! empty($files))
			{
				break;
			}
		}

		return $files;
	}

	/**
	 * installs or upgrades the migration table to the current schema
	 *
	 * @return	void
	 *
	 * @deprecated	Remove upgrade check in 1.4
	 */
	protected static function table_version_check()
	{
		$previous_connection = \DBUtil::get_connection();
		try
		{
			// set connection
			\DBUtil::set_connection(static::$connection);

			// if table does not exist
			if ( ! \DBUtil::table_exists(static::$table))
			{
				// create table
				\DBUtil::create_table(static::$table, static::$table_definition, array('id'));
			}

			// check if a table upgrade is needed (introduction migration field)
			elseif ( ! \DBUtil::field_exists(static::$table, array('migration')))
			{
				// get the current migration status
				$current = \DB::select()->from(static::$table)->order_by('type', 'ASC')->order_by('name', 'ASC')->execute(\DB::instance(static::$connection))->as_array();

				// drop the existing table, and recreate it in the new layout
				\DBUtil::drop_table(static::$table);
				\DBUtil::create_table(static::$table, static::$table_definition, array('id'));

				// check if we had a current migration status
				if ( ! empty($current))
				{
					// do we need to migrate from a v1.0 migration environment?
					if (isset($current[0]['current']))
					{
						// convert the current result into a v1.1. migration environment structure
						$current = array(0 => array('name' => 'default', 'type' => 'app', 'version' => $current[0]['current']));
					}

					// build a new config structure
					$configs = array();

					// convert the v1.1 structure to the v1.2 structure
					foreach ($current as $migration)
					{
						// find the migrations for this entry
						$migrations = static::find_migrations($migration['name'], $migration['type'], null, $migration['version']);

						// array to keep track of the migrations already run
						$config = array();

						// add the individual migrations found
						foreach ($migrations as $file)
						{
							$file = pathinfo($file['path']);

							// add this migration to the table
							\DB::insert(static::$table)->set(array(
								'name' => $migration['name'],
								'type' => $migration['type'],
								'migration' => $file['filename'],
							))->execute(\DB::instance(static::$connection));

							// and to the config
							$config[] = $file['filename'];
						}

						// create a config entry for this name and type if needed
						isset($configs[$migration['type']]) or $configs[$migration['type']] = array();
						$configs[$migration['type']][$migration['name']] = $config;
					}

					// write the updated migrations config back
					\Config::set('migrations.version', $configs);
					\Config::save(\Fuel::$env.DS.'migrations', 'migrations');
				}

				// delete any old migration config file that may exist
				is_file(APPPATH.'config'.DS.'migrations.php') and unlink(APPPATH.'config'.DS.'migrations.php');
			}

			// check if a table upgrade is needed (introduction primary key)
			elseif ( ! \DBUtil::field_exists(static::$table, array('id')))
			{
				// table for temporary storage
				$tmptable = static::$table . '_'. \Str::random('alnum', 8);

				// rename the migrations table
				\DBUtil::rename_table(static::$table, $tmptable);

				// create the new migrations table
				\DBUtil::create_table(static::$table, static::$table_definition, array('id'));

				// fill it using a select subquery
				\DB::insert(static::$table, array('type', 'name', 'migration'))
					->select(\DB::select('type', 'name', 'migration')->from($tmptable))
					->execute(\DB::instance(static::$connection));

				// drop the temporary table
				\DBUtil::drop_table($tmptable);
			}

		}
		finally
		{
			\DBUtil::set_connection($previous_connection);
		}
	}
}

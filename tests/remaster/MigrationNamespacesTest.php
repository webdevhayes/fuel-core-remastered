<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

// Loading the definition directly avoids an unsolicited database connection
// during PHPUnit discovery. The test explicitly invokes the real initializer.
require_once COREPATH.'classes/migrate.php';

final class MigrationNamespacesTest extends TestCase
{
	private array $config;
	private string $environment;
	private string $originalEnvironment;
	private string $root;
	private string $database;
	private string $previousConnection;
	private array $components = array();
	private array $extraDatabases = array();
	private array $originalItemCache;
	private mixed $originalDbutilConnection;

	protected function setUp(): void
	{
		\Config::load('db', true); \Config::load('migrations', true);
		$this->originalItemCache = (new \ReflectionProperty(\Config::class, 'itemcache'))->getValue();
		$this->originalDbutilConnection = \DBUtil::get_connection();
		$this->config = array('db' => \Config::get('db'), 'migrations' => \Config::get('migrations'), 'module_paths' => \Config::get('module_paths'), 'package_paths' => \Config::get('package_paths'));
		$this->originalEnvironment = \Fuel::$env;
		$this->environment = 'migration-'.bin2hex(random_bytes(6));
		\Fuel::$env = $this->environment;
		mkdir(APPPATH.'config'.DS.$this->environment, 0700, true);
		$this->root = FUEL_TEST_TMP.$this->environment.DS;
		foreach (array('app', 'modules', 'packages') as $directory) mkdir($this->root.$directory, 0700, true);
		$this->database = 'migrations-'.bin2hex(random_bytes(6));
		$this->previousConnection = 'prior-'.bin2hex(random_bytes(6));
		foreach (array($this->database, $this->previousConnection) as $name)
		{
			\Config::set('db.'.$name, array('type' => 'pdo', 'connection' => array('dsn' => 'sqlite::memory:')));
		}
		\Config::set('db.active', $this->database);
		\Config::set('migrations.connection', $this->database);
		\Config::set('migrations.version', array('app' => array('default' => array()), 'module' => array(), 'package' => array()));
		\Config::set('migrations.namespaces', array());
		\Config::set('migrations.flag', $this->root.'in-migration');
		\Config::set('module_paths', array($this->root.'modules'.DS));
		\Config::set('package_paths', array($this->root.'packages'.DS));
		\DBUtil::set_connection($this->previousConnection);
		MigrationNamespaceProbe::configure($this->root);
		MigrationNamespaceProbe::initialize();
		self::assertSame($this->previousConnection, \DBUtil::get_connection());
	}

	protected function tearDown(): void
	{
		foreach ($this->components as [$type, $name])
		{
			if ($type === 'module' && \Module::loaded($name)) \Module::unload($name);
			if ($type === 'package' && \Package::loaded($name)) \Package::unload($name);
		}
		\DBUtil::set_connection($this->originalDbutilConnection);
		foreach (array_merge(array($this->database, $this->previousConnection), $this->extraDatabases) as $name)
		{
			if (isset(\Database_Connection::$instances[$name])) \Database_Connection::$instances[$name]->disconnect();
			unset(\Database_Connection::$instances[$name]);
		}
		$path = APPPATH.'config'.DS.$this->environment;
		if (is_file($path.DS.'migrations.php')) unlink($path.DS.'migrations.php');
		rmdir($path);
		\Fuel::$env = $this->originalEnvironment;
		foreach ($this->config as $key => $value) \Config::set($key, $value);
		(new \ReflectionProperty(\Config::class, 'itemcache'))->setValue(null, $this->originalItemCache);
	}

	private function component(string $type, ?string $name = null): string
	{
		$name ??= $type.'x'.bin2hex(random_bytes(5));
		$directory = $this->root.($type === 'module' ? 'modules' : 'packages').DS.$name;
		mkdir($directory.DS.'migrations', 0700, true);
		if ($type === 'package') file_put_contents($directory.DS.'bootstrap.php', '<?php');
		$this->components[] = array($type, $name);
		return $name;
	}

	private function file(string $filename, string $namespace, string $class, string $up = '', string $down = '', string $name = 'default', string $type = 'app', string $extra = ''): string
	{
		$directory = $type === 'app' ? $this->root.'app' : $this->root.($type === 'module' ? 'modules' : 'packages').DS.$name.DS.'migrations';
		$path = $directory.DS.$filename;
		file_put_contents($path, '<?php namespace '.$namespace.'; '.$extra.' class '.$class.' { public function up() { '.$up.' } public function down() { '.$down.' } }');
		return $path;
	}

	private function history(): array
	{
		return \DB::select('type', 'name', 'migration')->from('migration')->order_by('id')->execute($this->database)->as_array();
	}

	public function testAppAndTwoComponentsReuseClassNamesWithSeparateHistoryAndDownDiscovery(): void
	{
		$module = $this->component('module'); $package = $this->component('package');
		$components = array(array('name' => 'default', 'type' => 'app'), array('name' => $module, 'type' => 'module'), array('name' => $package, 'type' => 'package'));
		foreach ($components as $component)
		{
			$this->file('001_create_items.php', \Migrate_Namespace::for_component($component['name'], $component['type']), 'Create_items', '', '', $component['name'], $component['type']);
		}
		self::assertCount(3, MigrationNamespaceProbe::preflight($components));
		foreach ($components as $component) self::assertSame(array('001_create_items'), MigrationNamespaceProbe::latest($component['name'], $component['type']));
		$history = $this->history(); self::assertCount(3, $history);
		self::assertSame(array('app', 'module', 'package'), array_column($history, 'type'));
		self::assertSame(array('default', $module, $package), array_column($history, 'name'));
		foreach (array_reverse($components) as $component) self::assertSame(array('001_create_items'), MigrationNamespaceProbe::down(null, $component['name'], $component['type']));
		self::assertSame(array(), $this->history());
		self::assertSame($this->previousConnection, \DBUtil::get_connection());
		self::assertFileDoesNotExist($this->root.'in-migration');
	}

	public function testLegacyNamespaceKeepsExistingHistoryAndIsNotRerun(): void
	{
		$class = 'Legacy_'.bin2hex(random_bytes(6)); $filename = '001_'.strtolower($class).'.php';
		$this->file($filename, 'Fuel\\Migrations', $class);
		self::assertSame(array(substr($filename, 0, -4)), MigrationNamespaceProbe::latest());
		self::assertSame(array(), MigrationNamespaceProbe::latest());
		self::assertCount(1, $this->history());
		self::assertSame(array(substr($filename, 0, -4)), MigrationNamespaceProbe::down());
		self::assertSame(array(), $this->history());
	}

	public function testNumericHistoryOrderSurvivesInitializationAndRevertsHighestVersionFirst(): void
	{
		$suffix = bin2hex(random_bytes(5)); $files = array();
		foreach (array('1', '2', '0003', '10') as $version)
		{
			$class = 'Version_'.$version.'_'.$suffix;
			$files[] = $version.'_'.strtolower($class);
			$this->file(end($files).'.php', \Migrate_Namespace::for_component(), $class);
		}
		self::assertSame($files, MigrationNamespaceProbe::latest());
		self::assertSame($files, \Config::get('migrations.version.app.default'));
		// Reload the real history table instead of trusting the in-memory list.
		MigrationNamespaceProbe::initialize();
		self::assertSame($files, MigrationNamespaceProbe::installed('default', 'app'));
		self::assertSame($files, \Config::get('migrations.version.app.default'));
		self::assertSame(array(array_pop($files)), MigrationNamespaceProbe::down());
		self::assertSame($files, \Config::get('migrations.version.app.default'));
		self::assertSame(array(array_pop($files)), MigrationNamespaceProbe::down());
		self::assertSame($files, MigrationNamespaceProbe::installed('default', 'app'));
	}

	public function testDottedPackageNameKeepsLiteralHistoryAndConfigIdentity(): void
	{
		$name = $this->component('package', 'dotted.name_'.bin2hex(random_bytes(5)));
		$this->file('001_dotted.php', \Migrate_Namespace::for_component($name, 'package'), 'Dotted', '', '', $name, 'package');
		self::assertSame(array('001_dotted'), MigrationNamespaceProbe::latest($name, 'package'));
		self::assertSame(array('001_dotted'), \Config::get('migrations')['version']['package'][$name] ?? null);
		self::assertArrayNotHasKey('dotted', \Config::get('migrations')['version']['package']);
		MigrationNamespaceProbe::initialize();
		self::assertSame(array(), MigrationNamespaceProbe::latest($name, 'package'));
		self::assertSame(array('001_dotted'), MigrationNamespaceProbe::down(null, $name, 'package'));
		self::assertSame(array(), $this->history());
		self::assertSame(array(), \Config::get('migrations')['version']['package'][$name]);
	}

	public function testNullMigrationConnectionUsesActiveDatabaseAndRestoresDbutilOverride(): void
	{
		\DB::instance($this->database)->query(0, 'DROP TABLE migration', false);
		\Config::set('migrations.connection', null);
		MigrationNamespaceProbe::initialize();
		self::assertSame($this->previousConnection, \DBUtil::get_connection());
		self::assertTrue(\DB::instance($this->database)->schema('table_exists', array('migration')));
		self::assertFalse(\DB::instance($this->previousConnection)->schema('table_exists', array('migration')));
		$class = 'Active_'.bin2hex(random_bytes(5));
		$file = '001_'.strtolower($class);
		$this->file($file.'.php', \Migrate_Namespace::for_component(), $class,
			'\\DBUtil::create_table("active_fixture", array("id" => array("type" => "integer")), array("id"));',
			'\\DBUtil::drop_table("active_fixture");');
		self::assertSame(array($file), MigrationNamespaceProbe::latest());
		self::assertTrue(\DB::instance($this->database)->schema('table_exists', array('active_fixture')));
		self::assertFalse(\DB::instance($this->previousConnection)->schema('table_exists', array('active_fixture')));
		self::assertSame(array($file), MigrationNamespaceProbe::down());
		self::assertFalse(\DB::instance($this->database)->schema('table_exists', array('active_fixture')));
		self::assertSame($this->previousConnection, \DBUtil::get_connection());
	}

	public function testDuplicateVersionsFailBeforeAnyFileIsIncludedOrEffectRuns(): void
	{
		$namespace = \Migrate_Namespace::for_component();
		$this->file('001_first.php', $namespace, 'First', '', '', 'default', 'app', '$GLOBALS["migration_included"] = true;');
		$this->file('01_second.php', $namespace, 'Second');
		unset($GLOBALS['migration_included']);
		try { MigrationNamespaceProbe::latest(); self::fail('Duplicate canonical versions must fail.'); }
		catch (\FuelException $error) { self::assertStringContainsString('Duplicate migration version', $error->getMessage()); }
		self::assertArrayNotHasKey('migration_included', $GLOBALS);
		self::assertSame(array(), $this->history());
		self::assertFileDoesNotExist($this->root.'in-migration');
	}

	public function testCrossComponentLegacyCollisionIsCaughtBeforeEitherFileIsIncluded(): void
	{
		$first = $this->component('module'); $second = $this->component('module');
		$class = 'Shared_'.bin2hex(random_bytes(5)); $filename = '001_'.strtolower($class).'.php';
		foreach (array($first, $second) as $name) $this->file($filename, 'Fuel\\Migrations', $class, '', '', $name, 'module', '$GLOBALS["collision_included"] = true;');
		unset($GLOBALS['collision_included']);
		try { MigrationNamespaceProbe::preflight(array(array('name' => $first, 'type' => 'module'), array('name' => $second, 'type' => 'module'))); self::fail('Conflicting declarations must fail.'); }
		catch (\FuelException $error) { self::assertStringContainsString('Duplicate migration declaration', $error->getMessage()); }
		self::assertArrayNotHasKey('collision_included', $GLOBALS); self::assertSame(array(), $this->history());
	}

	public function testAlreadyLoadedLegacyCollisionThrowsInsteadOfPhpRedeclarationFatal(): void
	{
		$first = $this->component('module'); $second = $this->component('module');
		$class = 'Loaded_'.bin2hex(random_bytes(5)); $filename = '001_'.strtolower($class).'.php';
		foreach (array($first, $second) as $name) $this->file($filename, 'Fuel\\Migrations', $class, '', '', $name, 'module');
		MigrationNamespaceProbe::latest($first, 'module');
		try { MigrationNamespaceProbe::latest($second, 'module'); self::fail('The second declaration must fail safely.'); }
		catch (\FuelException $error) { self::assertStringContainsString('already loaded from another file', $error->getMessage()); }
		self::assertCount(1, $this->history()); self::assertSame($first, $this->history()[0]['name']);
	}

	public function testFalseAndThrowableRestoreConnectionAndOwnedFlag(): void
	{
		foreach (array('false' => 'return false;', 'exception' => 'throw new \\RuntimeException("migration failure");', 'error' => 'throw new \\Error("migration error");') as $mode => $body)
		{
			$class = 'Fail_'.$mode.'_'.bin2hex(random_bytes(4));
			$file = $this->file('001_'.strtolower($class).'.php', \Migrate_Namespace::for_component(), $class, $body);
			try
			{
				$result = MigrationNamespaceProbe::latest();
				self::assertSame('false', $mode); self::assertSame(array(false), $result);
			}
			catch (\Throwable $error) { self::assertNotSame('false', $mode); self::assertStringContainsString('migration', $error->getMessage()); }
			self::assertSame($this->previousConnection, \DBUtil::get_connection());
			self::assertFileDoesNotExist($this->root.'in-migration'); self::assertSame(array(), $this->history());
			unlink($file);
		}
	}

	public function testPreexistingMaintenanceFlagIsPreserved(): void
	{
		file_put_contents($this->root.'in-migration', 'owned by deployment');
		$class = 'Flag_'.bin2hex(random_bytes(4));
		$this->file('001_'.strtolower($class).'.php', \Migrate_Namespace::for_component(), $class);
		MigrationNamespaceProbe::latest();
		self::assertSame('owned by deployment', file_get_contents($this->root.'in-migration'));
	}

	public function testRealSchemaMigrationCanRetryAfterFalseAndRevertWithUnchangedHistoryIdentity(): void
	{
		$class = 'Retry_'.bin2hex(random_bytes(5)); $file = '001_'.strtolower($class).'.php';
		$up = 'if (empty($GLOBALS["migration_retry_enabled"])) return false; \\DBUtil::create_table("retry_fixture", array("id" => array("type" => "integer")), array("id"));';
		$this->file($file, \Migrate_Namespace::for_component(), $class, $up, '\\DBUtil::drop_table("retry_fixture");');
		$GLOBALS['migration_retry_enabled'] = false;
		try
		{
			self::assertSame(array(false), MigrationNamespaceProbe::latest());
			self::assertSame(array(), $this->history());
			$GLOBALS['migration_retry_enabled'] = true;
			self::assertSame(array(substr($file, 0, -4)), MigrationNamespaceProbe::latest());
			self::assertTrue(\Database_Connection::instance($this->database)->schema('table_exists', array('retry_fixture')));
			self::assertFalse(\Database_Connection::instance($this->previousConnection)->schema('table_exists', array('retry_fixture')));
			self::assertSame(array(substr($file, 0, -4)), MigrationNamespaceProbe::down());
			self::assertFalse(\Database_Connection::instance($this->database)->schema('table_exists', array('retry_fixture')));
			self::assertSame(array(), $this->history());
		}
		finally { unset($GLOBALS['migration_retry_enabled']); }
	}

	public function testDuplicateClassAcrossVersionsFailsBeforeInclude(): void
	{
		$class = 'Duplicate_'.bin2hex(random_bytes(5));
		foreach (array('001', '002') as $version) $this->file($version.'_'.strtolower($class).'.php', \Migrate_Namespace::for_component(), $class);
		$this->expectException(\FuelException::class);
		$this->expectExceptionMessage('Duplicate migration declaration');
		MigrationNamespaceProbe::latest();
	}

	public function testSyntaxErrorIsRejectedBeforeEarlierMigrationRuns(): void
	{
		$class = 'Earlier_'.bin2hex(random_bytes(4));
		$this->file('001_'.strtolower($class).'.php', \Migrate_Namespace::for_component(), $class, '$GLOBALS["earlier_migration"] = true;');
		file_put_contents($this->root.'app/002_broken.php', '<?php namespace Broken; class Broken { invalid PHP');
		unset($GLOBALS['earlier_migration']);
		try { MigrationNamespaceProbe::latest(); self::fail('Syntax errors must be found before the first migration runs.'); }
		catch (\FuelException $e) { self::assertInstanceOf(\ParseError::class, $e->getPrevious()); }
		self::assertArrayNotHasKey('earlier_migration', $GLOBALS); self::assertSame(array(), $this->history());
	}

	public function testPackageBootstrapCannotCauseMigrationRedeclarationFatal(): void
	{
		$package = $this->component('package'); $class = 'Bootstrap_'.bin2hex(random_bytes(4));
		$this->file('001_'.strtolower($class).'.php', 'Fuel\\Migrations', $class, '', '', $package, 'package');
		file_put_contents($this->root.'packages/'.$package.'/bootstrap.php', '<?php namespace Fuel\\Migrations; class '.$class.' {}');
		try { MigrationNamespaceProbe::latest($package, 'package'); self::fail('Bootstrap collision must be rejected before include.'); }
		catch (\FuelException $e) { self::assertStringContainsString('already loaded from another file', $e->getMessage()); }
		self::assertSame(array(), $this->history()); self::assertFileDoesNotExist($this->root.'in-migration');
		self::assertSame($this->previousConnection, \DBUtil::get_connection());
	}

	public function testBraceNamespaceAndInterpolatedMethodStringsAreParsed(): void
	{
		$class = 'Braces_'.bin2hex(random_bytes(5)); $namespace = \Migrate_Namespace::for_component();
		$path = $this->root.'app/001_'.strtolower($class).'.php';
		file_put_contents($path, '<?php namespace '.$namespace.' { class '.$class.' { public function up() { $value = "ok"; $interpolated = "{$value}"; } public function down() {} } }');
		self::assertSame(array('001_'.strtolower($class)), MigrationNamespaceProbe::latest());
	}

	public function testChangingLoadedSourceRequiresANewProcess(): void
	{
		$class = 'Changed_'.bin2hex(random_bytes(5));
		$path = $this->file('001_'.strtolower($class).'.php', \Migrate_Namespace::for_component(), $class);
		MigrationNamespaceProbe::latest(); file_put_contents($path, file_get_contents($path).' // changed');
		$this->expectException(\FuelException::class); $this->expectExceptionMessage('start a fresh process');
		MigrationNamespaceProbe::down();
	}

	public function testMigrationHistoryAlwaysReadsPrimaryEvenWhenReplicaIsBehind(): void
	{
		$primaryName = 'migration-primary-'.bin2hex(random_bytes(5));
		$replicaName = 'migration-replica-'.bin2hex(random_bytes(5));
		$this->extraDatabases = array($primaryName, $replicaName);
		$config = array('type' => 'pdo', 'connection' => array('dsn' => 'sqlite::memory:'));
		\Config::set('db.'.$replicaName, $config);
		$config['readonly'] = array($replicaName); \Config::set('db.'.$primaryName, $config);
		foreach ($this->extraDatabases as $name)
		{
			\DB::instance($name)->query(0, 'CREATE TABLE migration (id INTEGER PRIMARY KEY AUTOINCREMENT, type TEXT, name TEXT, migration TEXT)', false);
		}
		$class = 'Applied_'.bin2hex(random_bytes(5)); $file = '001_'.strtolower($class);
		$this->file($file.'.php', \Migrate_Namespace::for_component(), $class, 'throw new \\RuntimeException("must not rerun applied migration");');
		\DB::instance($primaryName)->insert('migration')->set(array('type' => 'app', 'name' => 'default', 'migration' => $file))->execute();
		\Config::set('db.active', $primaryName); \Config::set('migrations.connection', $primaryName);
		MigrationNamespaceProbe::initialize();
		self::assertSame(array(), MigrationNamespaceProbe::latest());
		self::assertSame(1, (int) \DB::instance($primaryName)->count_records('migration'));
		self::assertSame(0, (int) \DB::instance($replicaName)->count_records('migration'));
	}

	public function testCustomNamespaceAndCollisionFreeDefaults(): void
	{
		$module = $this->component('module');
		$namespace = 'Project\\Custom_'.bin2hex(random_bytes(5));
		\Config::set('migrations.namespaces', array('module' => array($module => $namespace)));
		self::assertSame($namespace, \Migrate_Namespace::for_component($module, 'module'));
		$this->file('001_custom.php', $namespace, 'Custom', '', '', $module, 'module');
		self::assertSame(array('001_custom'), MigrationNamespaceProbe::latest($module, 'module'));
		$namespaces = array();
		foreach (array('my-blog', 'my_blog', 'My_blog', 'my/blog') as $name) $namespaces[] = strtolower(\Migrate_Namespace::for_component($name, 'module'));
		self::assertCount(4, array_unique($namespaces));
	}
}

final class MigrationNamespaceProbe extends \Fuel\Core\Migrate
{
	private static string $testRoot;
	public static function _init() {}
	public static function configure(string $root): void { static::$testRoot = $root; static::$migrations = array(); static::$connection = null; }
	public static function initialize(): void { parent::_init(); }
	public static function installed(string $name, string $type): array { return static::$migrations[$type][$name] ?? array(); }
	protected static function _find_app($name = null) { return glob(static::$testRoot.'app'.DS.'*_*.php'); }
}

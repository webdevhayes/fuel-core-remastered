<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
require_once COREPATH.'classes/migrate.php';

final class MigrationLifecycleCoverageTest extends TestCase
{
    private array $state;
    private string $root;
    private string $db;
    private string $env;
    private mixed $connection;
    protected function setUp(): void
    {
        \Config::load('db', true); \Config::load('migrations', true);
        $this->state = [];
        foreach (['items', 'itemcache', 'loaded_files'] as $key) $this->state[$key] = (new \ReflectionProperty(\Config::class, $key))->getValue();
        $this->connection = \DBUtil::get_connection(); $this->env = \Fuel::$env;
        $this->db = 'lifecycle_'.bin2hex(random_bytes(6));
        $this->root = FUEL_TEST_TMP.$this->db.DS; mkdir($this->root.'migrations', 0700, true);
        \Fuel::$env = $this->db; mkdir(APPPATH.'config'.DS.$this->db, 0700, true);
        \Config::set('db.'.$this->db, ['type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:']]);
        \Config::set('migrations.connection', $this->db);
        \Config::set('migrations.version', []); \Config::set('migrations.namespaces', []);
        \Config::set('migrations.flag', $this->root.'flag');
        MigrationLifecycleProbe::configure($this->root, $this->db);
    }
    protected function tearDown(): void
    {
        \DBUtil::set_connection($this->connection);
        if (isset(\Database_Connection::$instances[$this->db])) \Database_Connection::$instances[$this->db]->disconnect();
        unset(\Database_Connection::$instances[$this->db]);
        $directory = APPPATH.'config'.DS.$this->db;
        if (is_file($directory.DS.'migrations.php')) unlink($directory.DS.'migrations.php');
        rmdir($directory); \Fuel::$env = $this->env;
        foreach ($this->state as $key=>$value) (new \ReflectionProperty(\Config::class, $key))->setValue(null, $value);
        unset($GLOBALS['migration_lifecycle_calls']);
    }
    private function file(int $version, string $extra = '', string $up = '', string $down = ''): string
    {
        $class = 'Lifecycle_'.bin2hex(random_bytes(6)); $file = sprintf('%03d_', $version).strtolower($class);
        file_put_contents($this->root.'migrations/'.$file.'.php', '<?php namespace '.\Migrate_Namespace::for_component().'; class '.$class.' { public function up() { $GLOBALS["migration_lifecycle_calls"][]="up"; '.$up.' } public function down() { $GLOBALS["migration_lifecycle_calls"][]="down"; '.$down.' } '.$extra.' }');
        return $file;
    }
    public function testStepVersionCurrentAndHistoryQueries(): void
    {
        $one=$this->file(1); $two=$this->file(2); $three=$this->file(3);
        MigrationLifecycleProbe::initialize();
        self::assertFalse(MigrationLifecycleProbe::has('missing','default'));
        self::assertFalse(MigrationLifecycleProbe::has('app','missing'));
        self::assertSame([], MigrationLifecycleProbe::current());
        self::assertSame([], MigrationLifecycleProbe::down());
        \Config::set('migrations.version.app.default',['999_missing']);
        self::assertSame([], MigrationLifecycleProbe::down());
        \Config::set('migrations.version.app.default',[]);
        self::assertSame([$one], MigrationLifecycleProbe::up());
        self::assertTrue(MigrationLifecycleProbe::has('app','default'));
        self::assertFalse(MigrationLifecycleProbe::has('app','missing'));
        self::assertTrue(MigrationLifecycleProbe::has('app','default','0'));
        self::assertFalse(MigrationLifecycleProbe::has('app','default',99));
        self::assertSame([$two,$three], MigrationLifecycleProbe::version(3));
        self::assertSame([], MigrationLifecycleProbe::up());
        self::assertSame([$three,$two], MigrationLifecycleProbe::version(1));
        self::assertSame([], MigrationLifecycleProbe::current());
        self::assertSame([$two,$three], MigrationLifecycleProbe::up(3));
        self::assertSame([$three,$two], MigrationLifecycleProbe::down(1));
        self::assertSame([$one], MigrationLifecycleProbe::down());
        self::assertSame(0, (int)\DB::instance($this->db)->count_records('migration'));
        self::assertFileDoesNotExist($this->root.'flag');
    }
    public function testBeforeFailurePreventsActionsAndHistory(): void
    {
        $this->file(1,'public function before() { $GLOBALS["migration_lifecycle_calls"][]="before"; return false; }');
        MigrationLifecycleProbe::initialize(); self::assertSame([false], MigrationLifecycleProbe::latest());
        self::assertSame(['before'], $GLOBALS['migration_lifecycle_calls']);
        self::assertSame(0, (int)\DB::instance($this->db)->count_records('migration'));
    }
    public function testAfterFailureReversesBothDirectionsWithoutChangingHistory(): void
    {
        $file=$this->file(1,'public function after() { return false; }');
        MigrationLifecycleProbe::initialize(); self::assertSame([false], MigrationLifecycleProbe::latest());
        self::assertSame(['up','down'], $GLOBALS['migration_lifecycle_calls']);
        MigrationLifecycleProbe::install($file);
        self::assertSame([false], MigrationLifecycleProbe::down());
        self::assertSame(['up','down','down','up'], $GLOBALS['migration_lifecycle_calls']);
        self::assertSame(1, (int)\DB::instance($this->db)->count_records('migration'));
    }
    public function testLegacyVersionHistoryIsExpandedWithoutExecutingMigrations(): void
    {
        $one=$this->file(1); $two=$this->file(2);
        \DB::instance($this->db)->query(0,'CREATE TABLE migration (type TEXT, name TEXT, version INTEGER)',false);
        \DB::instance($this->db)->query(0,"INSERT INTO migration VALUES ('app','default',2)",false);
        MigrationLifecycleProbe::initialize();
        self::assertSame([$one,$two], \Config::get('migrations.version.app.default'));
        self::assertSame([$one,$two], array_column(\DB::select()->from('migration')->execute($this->db)->as_array(),'migration'));
        self::assertArrayNotHasKey('migration_lifecycle_calls',$GLOBALS);
        self::assertArrayHasKey('id', \DB::instance($this->db)->list_columns('migration'));
    }
    public function testLegacyCurrentAndMissingPrimaryKeyUpgradePreserveHistory(): void
    {
        $one=$this->file(1);
        $db=\DB::instance($this->db);
        $db->query(0,'CREATE TABLE migration (type TEXT, name TEXT, current INTEGER)',false);
        $db->query(0,"INSERT INTO migration VALUES ('app','default',1)",false);
        MigrationLifecycleProbe::initialize(); self::assertSame([$one],\Config::get('migrations.version.app.default'));
        $db->query(0,'DROP TABLE migration',false);
        $db->query(0,'CREATE TABLE migration (type TEXT, name TEXT, migration TEXT)',false);
        \DB::insert('migration')->set(['type'=>'app','name'=>'default','migration'=>$one])->execute($this->db);
        MigrationLifecycleProbe::initialize();
        self::assertArrayHasKey('id',$db->list_columns('migration'));
        self::assertSame($one,\DB::select('migration')->from('migration')->execute($this->db)->get('migration'));
        self::assertSame(['migration'],$db->list_tables());
    }
    public function testMalformedHistoryProducesDomainExceptionWithoutWarnings(): void
    {
        MigrationLifecycleProbe::initialize();
        \Config::set('migrations.version.app.default',['123']);
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Could not determine a valid version from 123.');
        MigrationLifecycleProbe::version();
    }
    public function testValidationAndDiscoveryRejectBadInput(): void
    {
        foreach ([false,'invalid'] as $version) {
            try { MigrationLifecycleProbe::normalise($version); self::fail('Invalid version accepted'); }
            catch (\InvalidArgumentException $error) { self::assertStringContainsString('version',strtolower($error->getMessage())); }
        }
        try { MigrationLifecycleProbe::preflight([[]]); self::fail('Incomplete component accepted'); }
        catch (\InvalidArgumentException $error) { self::assertStringContainsString('name and type',$error->getMessage()); }
        try { MigrationLifecycleProbe::direction('sideways'); self::fail('Invalid direction accepted'); }
        catch (\InvalidArgumentException $error) { self::assertStringContainsString('direction',$error->getMessage()); }
        \Config::set('migrations.version.app.default',false); self::assertSame([],MigrationLifecycleProbe::current());
        file_put_contents($this->root.'migrations/001_bad-name.php','<?php');
        try { MigrationLifecycleProbe::preflight([['name'=>'default','type'=>'app']]); self::fail('Bad filename accepted'); }
        catch (\FuelException $error) { self::assertStringContainsString('Invalid migration filename',$error->getMessage()); }
    }
    public function testGlobalModuleAndPackageDiscoveryAndApplicationFolder(): void
    {
        foreach (['module','package'] as $type) {
            $dir=$this->root.$type.'/component/migrations/'; mkdir($dir,0700,true);
            file_put_contents($dir.'001_example.php','<?php');
            \Config::set($type.'_paths',[$this->root.$type.'/']);
            self::assertSame([$dir.'001_example.php'],MigrationLifecycleProbe::discover($type));
        }
        $file=$this->file(1);
        // Absolute temporary location reached relative to the fixed application root.
        \Config::set('migrations.folder',str_repeat('../',count(explode('/',trim(str_replace('\\','/',APPPATH),'/')))).ltrim($this->root,'/').'migrations/');
        self::assertSame([realpath($this->root.'migrations/'.$file.'.php')],array_map('realpath',MigrationLifecycleProbe::applicationFiles()));
    }
    public function testInvalidMigrationDeclarationsNeverRunActions(): void
    {
        MigrationLifecycleProbe::initialize();
        foreach (['class Unrelated_%s {}','interface %s {}','abstract class %s { public function up() {} public function down() {} }','class %s { public function up() {} }','class %s { private function up() {} public function down() {} }'] as $template) {
            $class='Invalid_'.bin2hex(random_bytes(6)); $path=$this->root.'migrations/001_'.strtolower($class).'.php';
            file_put_contents($path,'<?php namespace '.\Migrate_Namespace::for_component().'; '.sprintf($template,$class));
            try { MigrationLifecycleProbe::latest(); self::fail('Invalid declaration accepted'); }
            catch (\FuelException $error) { self::assertStringContainsString('Migration',$error->getMessage()); }
            self::assertSame(0,(int)\DB::instance($this->db)->count_records('migration'));
            self::assertFileDoesNotExist($this->root.'flag'); unlink($path);
        }
    }
    public function testChangedSourceAndUnavailableSourceAreRejected(): void
    {
        MigrationLifecycleProbe::initialize(); $file=$this->file(1); $path=$this->root.'migrations/'.$file.'.php';
        $found=MigrationLifecycleProbe::preflight([['name'=>'default','type'=>'app']])['app:default'];
        file_put_contents($path,file_get_contents($path).' // changed after validation');
        try { MigrationLifecycleProbe::executeBatch($found); self::fail('Changed source accepted'); }
        catch (\FuelException $error) { self::assertStringContainsString('changed after preflight',$error->getMessage()); }
        chmod($path,0000); clearstatcache(true,$path);
        try { MigrationLifecycleProbe::preflight([['name'=>'default','type'=>'app']]); self::fail('Unreadable source accepted'); }
        catch (\FuelException $error) { self::assertStringContainsString('unavailable',$error->getMessage()); }
        finally { chmod($path,0600); }
    }
    public function testFlagCreationFailurePreservesConnectionAndHistory(): void
    {
        MigrationLifecycleProbe::initialize(); $this->file(1);
        \Config::set('migrations.flag',$this->root.'nonexistent/flag');
        try { MigrationLifecycleProbe::latest(); self::fail('Unwritable flag accepted'); }
        catch (\FuelException $error) { self::assertStringContainsString('Could not create',$error->getMessage()); }
        self::assertSame($this->connection,\DBUtil::get_connection());
        self::assertSame(0,(int)\DB::instance($this->db)->count_records('migration'));
    }
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testReadFailureAfterReadableCheckProducesSourceException(): void
    {
        require __DIR__.'/fixtures/migration-lifecycle-boundary.php';
        $file=$this->file(1); $path=$this->root.'migrations/'.$file.'.php';
        self::assertTrue(is_readable($path)); self::assertNotFalse(file_get_contents($path));
        $GLOBALS['migration_lifecycle_read_failure']=$path;
        try { MigrationLifecycleProbe::preflight([['name'=>'default','type'=>'app']]); self::fail('Read failure accepted'); }
        catch (\FuelException $error) { self::assertSame('Could not read migration source: '.$path,$error->getMessage()); }
        finally { unset($GLOBALS['migration_lifecycle_read_failure']); }
        self::assertSame(file_get_contents($path),\Fuel\Core\file_get_contents($path));
    }
    public function testNamespaceValidationRejectsInvalidOverrides(): void
    {
        foreach ([false, ['app'=>['default'=>42]], ['app'=>['default'=>'bad-name']], ['app'=>['default'=>'__halt_compiler']], ['app'=>['default'=>'namespace\\Project']]] as $overrides)
        {
            \Config::set('migrations.namespaces',$overrides);
            try { \Migrate_Namespace::for_component(); self::fail('Invalid namespace accepted'); }
            catch (\InvalidArgumentException $error) { self::assertStringContainsString('namespace', $error->getMessage()); }
        }
        \Config::set('migrations.namespaces',['app'=>['default'=>'\\Project\\Migrations\\']]);
        self::assertSame('Project\\Migrations',\Migrate_Namespace::for_component());
        try { \Migrate_Namespace::for_component('../escape'); self::fail('Traversal accepted'); }
        catch (\InvalidArgumentException $error) { self::assertStringContainsString('component', $error->getMessage()); }
    }
}
final class MigrationLifecycleProbe extends \Fuel\Core\Migrate
{
    private static string $root;
    public static function _init() {}
    public static function configure(string $root,string $connection): void { self::$root=$root; static::$connection=$connection; static::$migrations=[]; }
    public static function initialize(): void { parent::_init(); }
    public static function executeBatch($batch) { return parent::run($batch,'default','app'); }
    public static function normalise($version) { return parent::normalise_version($version); }
    public static function direction($direction) { return parent::run([], 'default','app',$direction); }
    public static function discover($type) { return $type === 'module' ? parent::_find_module() : parent::_find_package(); }
    public static function applicationFiles() { return parent::_find_app(); }
    public static function install(string $file): void { parent::write_install('default','app',$file); }
    protected static function _find_app($name=null) { return glob(self::$root.'migrations/*_*.php'); }
}

<?php
namespace Fuel\Core\Tests\Remaster;
require_once __DIR__.'/lifecycle-service-environment.php';
trait DatabaseLifecycleFixture
{
    private array $lifecycleConnections=[];
    private array $lifecycleTables=[];
    private $savedDbUtilConnection;
    private array $savedConfig;
    private $savedConfigCache;
    private array $savedConfigFiles;
    private bool $savedProfiling;
    private array $savedMysqliDatabases;
    protected function setUp(): void {
        class_exists('Database_Connection');class_exists('DBUtil');class_exists('Database_MySQLi_Connection');
        $this->savedMysqliDatabases=(new \ReflectionProperty(\Database_MySQLi_Connection::class,'_current_databases'))->getValue();
        $this->savedDbUtilConnection=\DBUtil::get_connection();$this->savedConfig=\Config::$items;$this->savedConfigFiles=\Config::$loaded_files;$this->savedConfigCache=(new \ReflectionProperty(\Config::class,'itemcache'))->getValue();$this->savedProfiling=\Fuel::$profiling;
    }
    protected function tearDown(): void {
        $cleanupErrors=[];
        foreach(array_reverse($this->lifecycleTables) as [$db,$table]){try{$db->schema('drop_table',[$table]);}catch(\Throwable $error){$cleanupErrors[]=$error->getMessage();}}
        foreach($this->lifecycleConnections as [$name,$db]){$db->disconnect();unset(\Database_Connection::$instances[$name]);}
        \DBUtil::set_connection($this->savedDbUtilConnection);\Config::$items=$this->savedConfig;\Config::$loaded_files=$this->savedConfigFiles;(new \ReflectionProperty(\Config::class,'itemcache'))->setValue(null,$this->savedConfigCache);\Fuel::$profiling=$this->savedProfiling;
        (new \ReflectionProperty(\Database_MySQLi_Connection::class,'_current_databases'))->setValue(null,$this->savedMysqliDatabases);
        if($cleanupErrors)self::fail('Database fixture cleanup failed: '.implode('; ',$cleanupErrors));
    }
    private function lifecycleConfig(string $engine,array $extra=[]): array {
        if($engine==='sqlite')$config=['type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:'],'charset'=>'UTF-8'];
        elseif($engine==='pgsql')$config=['type'=>'pdo','connection'=>['dsn'=>LifecycleServiceEnvironment::required('FUEL_TEST_PGSQL_DSN'),'username'=>LifecycleServiceEnvironment::required('FUEL_TEST_PGSQL_USER'),'password'=>LifecycleServiceEnvironment::required('FUEL_TEST_PGSQL_PASSWORD',true)],'charset'=>'UTF8','identifier'=>'"'];
        else {
            $connection=LifecycleServiceEnvironment::mysql();
            $config=['type'=>$engine==='mysqli'?'mysqli':($engine==='mysql'?'mysql':'pdo'),'connection'=>$connection,'charset'=>'utf8mb4','identifier'=>'`'];
        }
        return \Arr::merge(['enable_cache'=>true,'profiling'=>false,'table_prefix'=>''],$config,$extra);
    }
    private function lifecycleDb(string $engine,array $extra=[]): \Fuel\Core\Database_Connection {
        $name='lifecycle-'.$engine.'-'.bin2hex(random_bytes(6));$db=\Database_Connection::instance($name,$this->lifecycleConfig($engine,$extra));$this->lifecycleConnections[]=[$name,$db];return $db;
    }
    private function lifecycleTable(\Fuel\Core\Database_Connection $db,string $suffix='rows'): string {
        $table='coverage_lifecycle_'.bin2hex(random_bytes(6)).'_'.$suffix;$this->lifecycleTables[]=[$db,$table];return $table;
    }
    private function useLifecycleDb(\Fuel\Core\Database_Connection $db): void {
        foreach($this->lifecycleConnections as [$name,$connection])if($db===$connection){\DBUtil::set_connection($name);return;}
        throw new \LogicException('Unknown fixture connection');
    }
}

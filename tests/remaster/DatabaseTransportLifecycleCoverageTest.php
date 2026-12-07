<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
require_once __DIR__.'/fixtures/database-lifecycle-fixture.php';
require_once __DIR__.'/fixtures/database-lifecycle-boundaries.php';
final class DatabaseTransportLifecycleCoverageTest extends TestCase
{
    use DatabaseLifecycleFixture;
    public static function drivers(): array {return [['mysqli'],['mysql'],['pdo-mysql'],['pgsql'],['sqlite']];}
    #[DataProvider('drivers')]
    public function testActualConnectionsQueryResultsErrorsQuotingAndNestedTransactions(string $driver): void {
        $db=$this->lifecycleDb($driver,['command'=>$driver==='sqlite'?'PRAGMA foreign_keys=ON':'SET application_name = \'fixture\'']);
        if(in_array($driver,['mysqli','mysql','pdo-mysql'],true)){
            $config=(new \ReflectionProperty($db,'_config'))->getValue($db);$config['command']='SET @coverage_lifecycle=7';(new \ReflectionProperty($db,'_config'))->setValue($db,$config);
        }
        $db->connect();$db->connect();self::assertTrue($db->has_connection());self::assertSame(7,(int)$db->query(\DB::SELECT,'SELECT 7 AS value',false)->get('value'));self::assertSame('SELECT 7 AS value',$db->last_query);
        foreach([true,false] as $cache){$result=$db->query(\DB::SELECT,'SELECT 1 AS id UNION ALL SELECT 2',false,$cache);self::assertSame([1,2],array_map('intval',$result->as_array(null,'id')));}
        foreach([true,DatabaseLifecycleRow::class] as $object){$row=$db->query(\DB::SELECT,'SELECT 3 AS id',$object,true)->current();self::assertSame(3,(int)$row->id);}
        self::assertSame("O'Reilly",$db->query(\DB::SELECT,'SELECT '.$db->escape("O'Reilly").' AS value',false)->get('value'));
        self::assertNotEmpty($db->error_info());self::assertTrue($db->start_transaction());self::assertTrue($db->start_transaction());self::assertTrue($db->rollback_transaction(false));self::assertTrue($db->commit_transaction());self::assertFalse($db->in_transaction());
        $table=$this->lifecycleTable($db);$db->schema('create_table',[$table,['id'=>['type'=>'integer'],'value'=>['type'=>'varchar','constraint'=>40]],['id']]);
        $db->insert($table)->set(['id'=>1,'value'=>'initial'])->execute();self::assertSame(1,$db->update($table)->set(['value'=>'changed'])->where('id',1)->execute());self::assertSame('changed',$db->select(['value'])->from($table)->execute()->get('value'));self::assertSame(1,$db->delete($table)->where('id',1)->execute());
        try{$db->query(\DB::SELECT,'SELECT * FROM coverage_missing_'.bin2hex(random_bytes(8)),false);self::fail('Missing table must fail');}catch(\Database_Exception $error){self::assertNotSame('',(string)$error->getCode());}
        self::assertTrue($db->disconnect());self::assertFalse($db->has_connection());
    }
    public static function mysqlDrivers(): array {return [['mysqli'],['mysql'],['pdo-mysql']];}
    #[DataProvider('mysqlDrivers')]
    public function testMysqlMetadataCoversColumnFamiliesIndexesAndFiltering(string $driver): void {
        $db=$this->lifecycleDb($driver);$table=$this->lifecycleTable($db);
        $db->query(0,'CREATE TABLE '.$db->quote_table($table)." (id INTEGER PRIMARY KEY, flag TINYINT(1), amount DECIMAL(10,2), short_binary BINARY(2), varying_binary VARBINARY(3), fixed_text CHAR(4), label VARCHAR(7), notes TEXT, choices ENUM('new','old'), tags SET('one','two'), INDEX label_idx (label), UNIQUE INDEX choice_idx (choices))",false);
        $columns=$db->list_columns($table);if($driver!=='pdo-mysql')self::assertSame('PRI',$columns['id']['key']);self::assertSame('10',$columns['amount']['numeric_precision']);self::assertSame('2',$columns['amount']['numeric_scale']);self::assertSame('2',$columns['short_binary']['character_maximum_length']);self::assertSame(['new','old'],$columns['choices']['options']);self::assertSame(['one','two'],$columns['tags']['options']);self::assertSame(['label'],array_keys($db->list_columns($table,'label')));
        if($driver!=='pdo-mysql'){self::assertContains($table,$db->list_tables());self::assertSame([$table],$db->list_tables($table));self::assertContains('label_idx',array_column($db->list_indexes($table),'name'));self::assertCount(1,$db->list_indexes($table,'label_idx'));}
        else{try{$db->list_tables();self::fail('Generic PDO does not implement tables');}catch(\FuelException $error){self::assertStringContainsString('not supported',$error->getMessage());}$this->expectException(\FuelException::class);$db->list_indexes($table);}
    }
    public function testMysqlPersistentAndCompressedConnectionsKeepTheSelectedDatabase(): void {
        $db=$this->lifecycleDb('mysqli',['connection'=>['persistent'=>true,'compress'=>true,'socket'=>'ignored-for-remote-host']]);
        $defaultPort=ini_get('mysqli.default_port');
        try {ini_set('mysqli.default_port',(string)$this->lifecycleConfig('mysqli')['connection']['port']);$db->connect();}
        finally {ini_set('mysqli.default_port',$defaultPort);}
        $other=$this->lifecycleDb('mysqli',['connection'=>['persistent'=>true,'database'=>'information_schema']]);$other->connect();
        self::assertSame($this->lifecycleConfig('mysqli')['connection']['database'],$db->query(\DB::SELECT,'SELECT DATABASE() AS name',false)->get('name'));
        self::assertSame('information_schema',$other->query(\DB::SELECT,'SELECT DATABASE() AS name',false)->get('name'));
    }
    public function testPdoPersistentCompressionAndPostConnectCommands(): void {
        $db=$this->lifecycleDb('mysql',['connection'=>['persistent'=>true,'compress'=>true],'command'=>'SET @coverage_lifecycle=9']);self::assertSame(9,(int)$db->query(\DB::SELECT,'SELECT @coverage_lifecycle AS value',false)->get('value'));self::assertSame('mysql',$db->driver_name());
    }
    public static function badDrivers(): array {return [['mysqli'],['mysql'],['pdo-mysql'],['pgsql']];}
    #[DataProvider('badDrivers')]
    public function testRejectedAuthenticationMasksCredentialsAndLeavesNoConnection(string $driver): void {
        $password='coverage-rejected-'.bin2hex(random_bytes(5));$db=$this->lifecycleDb($driver,['connection'=>['password'=>$password]]);
        try{$db->connect();self::fail('Wrong credentials must be rejected');}catch(\Database_Exception $error){self::assertStringNotContainsString($password,$error->getMessage());self::assertFalse($db->has_connection());}
    }
    public function testPdoSilentErrorsStillBecomeDatabaseExceptions(): void {
        $db=$this->lifecycleDb('sqlite',['attrs'=>[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_SILENT]]);
        $db->connection()->setAttribute(\PDO::ATTR_ERRMODE,\PDO::ERRMODE_SILENT);
        $this->expectException(\Database_Exception::class);$db->query(\DB::SELECT,'SELECT * FROM coverage_missing_table',false);
    }
    public function testMysqliNonExceptionModeStillReportsFailedQueries(): void {
        $mode=(new \mysqli_driver())->report_mode;\mysqli_report(MYSQLI_REPORT_OFF);
        try{$db=$this->lifecycleDb('mysqli');try{$db->query(\DB::SELECT,'SELECT * FROM coverage_missing_'.bin2hex(random_bytes(5)),false);self::fail('SQL error must not be ignored');}catch(\Database_Exception $error){self::assertStringContainsString('coverage_missing_',$error->getMessage());}}
        finally{\mysqli_report($mode);}
    }
    public function testProfilingQueriesPreserveRealResultsAndDropFailedBenchmarks(): void {
        $saved=[];foreach(['profiler','query'] as $name)$saved[$name]=(new \ReflectionProperty(\Profiler::class,$name))->getValue();
        try{\Profiler::reset();\Profiler::init();foreach(['mysqli','pdo-mysql'] as $driver){$db=$this->lifecycleDb($driver,['profiling'=>true]);\Config::set('profiling_paths',[COREPATH]);self::assertSame(7,(int)$db->query(\DB::SELECT,'SELECT 7 AS value',false)->get('value'));\Config::set('profiling_paths',[]);try{$db->query(\DB::SELECT,'SELECT * FROM coverage_missing_'.bin2hex(random_bytes(5)),false);self::fail('Missing table must fail');}catch(\Database_Exception $error){self::assertStringContainsString('coverage_missing_',$error->getMessage());}}}
        finally{foreach($saved as $name=>$value)(new \ReflectionProperty(\Profiler::class,$name))->setValue(null,$value);}
    }
    public function testLegacyMysqlReconnectsAfterItsOwnServerConnectionIsKilled(): void {
        $db=$this->lifecycleDb('mysql');$id=(int)$db->query(\DB::SELECT,'SELECT CONNECTION_ID() AS id',false)->get('id');$killer=$this->lifecycleDb('mysqli');
        $killer->query(0,'KILL CONNECTION '.$id,false);
        self::assertSame(7,(int)$db->query(\DB::SELECT,'SELECT 7 AS value',false)->get('value'));self::assertNotSame($id,(int)$db->query(\DB::SELECT,'SELECT CONNECTION_ID() AS id',false)->get('id'));
    }
    public function testMysqliDefaultPortCharsetFailureAndDatabaseSelectionFailure(): void {
        $defaultPort=ini_get('mysqli.default_port');$servicePort=$this->lifecycleConfig('mysqli')['connection']['port'];
        try {ini_set('mysqli.default_port',(string)$servicePort);$db=$this->lifecycleDb('mysqli',['connection'=>['port'=>'']]);self::assertSame(1,(int)$db->query(\DB::SELECT,'SELECT 1 AS value',false)->get('value'));}
        finally {ini_set('mysqli.default_port',$defaultPort);}
        $mode=(new \mysqli_driver())->report_mode;\mysqli_report(MYSQLI_REPORT_OFF);
        try{
            try{$db->set_charset('coverage_invalid_charset');self::fail('Unknown charset must fail');}catch(\Database_Exception $error){self::assertNotSame(0,$error->getDbCode());}
            $config=(new \ReflectionProperty($db,'_config'))->getValue($db);$config['connection']['database']='coverage_absent_'.bin2hex(random_bytes(6));(new \ReflectionProperty($db,'_config'))->setValue($db,$config);
            try{(new \ReflectionMethod($db,'_select_db'))->invoke($db,$config['connection']['database']);self::fail('Unknown database must fail');}catch(\Database_Exception $error){self::assertStringContainsString('coverage_absent_',$error->getMessage());}
        }finally{\mysqli_report($mode);}
    }
    public function testMysqliRejectsMultipleResultsetsAndCanReconnectAfterAbort(): void {
        $db=$this->lifecycleDb('mysqli');$routine='coverage_lifecycle_'.bin2hex(random_bytes(8));
        $db->query(0,'CREATE PROCEDURE `'.$routine.'`() BEGIN SELECT 1 AS first; SELECT 2 AS second; END',false);
        try{try{$db->query(\DB::SELECT,'CALL `'.$routine.'`()',false,true);self::fail('Multiple resultsets must fail');}catch(\Database_Exception $error){self::assertStringContainsString('multiple resultsets',$error->getMessage());}}
        finally{$db->disconnect();$db->connect();$db->query(0,'DROP PROCEDURE `'.$routine.'`',false);}
        self::assertSame(7,(int)$db->query(\DB::SELECT,'SELECT 7 AS value',false)->get('value'));
    }
    public function testCacheFactoriesAndFullTransactionRollbackAreUsable(): void {
        foreach(['mysqli','sqlite'] as $driver){$db=$this->lifecycleDb($driver);$cached=$db->cache([['id'=>4]],'fixture SQL',false);self::assertSame(4,(int)$cached->get('id'));self::assertSame($cached,$cached->cached());
            self::assertTrue($db->start_transaction());self::assertTrue($db->start_transaction());self::assertTrue($db->commit_transaction());self::assertTrue($db->rollback_transaction());self::assertFalse($db->in_transaction());
        }
    }
    public function testLegacyMysqlColumnMetadataPreservesOlderIntegerDisplayWidths(): void {
        $db=$this->lifecycleDb('mysql');$column=(new \ReflectionMethod($db,'_list_column'))->invoke($db,['type'=>'int'],['Extra'=>'','Key'=>'PRI'],'int',11);self::assertSame(11,$column['display']);self::assertSame('PRI',$column['key']);
    }
    public function testPostgresqlDefaultIdentifierIsAppliedAndUnsafeIdentifierIsRejected(): void {
        $db=$this->lifecycleDb('pgsql',['identifier'=>null]);self::assertSame('"field"',$db->quote_identifier('field'));
        $this->expectException(\InvalidArgumentException::class);$this->lifecycleDb('pgsql',['identifier'=>'`']);
    }
    public function testPartialPdoConnectionFailurePreservesNativeDatabaseErrorCode(): void {
        $db=$this->lifecycleDb('sqlite',['type'=>'lifecyclepdo','charset'=>false,'lifecycle_post_connect_failure'=>true]);
        try{$db->connect();self::fail('Native setup query must fail');}catch(\Database_Exception $error){self::assertInstanceOf(\PDOException::class,$error->getPrevious());self::assertSame(1,$error->getDbCode());}
    }
    public static function droppedPdoModes(): array {return [[\PDO::ERRMODE_EXCEPTION],[\PDO::ERRMODE_SILENT]];}
    #[DataProvider('droppedPdoModes')]
    public function testPdoErrorsRemainActionableWhenAdapterDropsItsConnection(int $errorMode): void {
        $db=$this->lifecycleDb('sqlite',['type'=>'lifecyclepdo','charset'=>false,'lifecycle_drop_on_failure'=>true]);$db->connection()->setAttribute(\PDO::ATTR_ERRMODE,$errorMode);
        try{$db->query(\DB::SELECT,'SELECT * FROM coverage_missing_table',false);self::fail('Native query must fail');}catch(\Database_Exception $error){self::assertSame(0,$error->getDbCode());self::assertFalse($db->has_connection());self::assertStringContainsString('coverage_missing_table',$error->getMessage());}
    }
    public function testMysqliCloseFailureIsReportedWithoutDiscardingConnection(): void {
        $config=$this->lifecycleConfig('mysqli');$connection=$config['connection'];$native=new DatabaseLifecycleCloseFailureMysqli($connection['hostname'],$connection['username'],$connection['password'],$connection['database'],$connection['port']);$db=$this->lifecycleDb('mysqli');(new \ReflectionProperty($db,'_connection'))->setValue($db,$native);
        try{self::assertFalse($db->disconnect());self::assertTrue($db->has_connection());}finally{$native->failClose=false;self::assertTrue($db->disconnect());}
    }
    public function testMysqliEscapingFailsClosedWhenAdapterCannotEscape(): void {
        $db=$this->lifecycleDb('mysqli');(new \ReflectionProperty($db,'_connection'))->setValue($db,new DatabaseLifecycleRejectingEscape());
        try{$db->escape("quoted ' value");self::fail('Refused escaping must fail');}catch(\Database_Exception $error){self::assertSame(500,$error->getDbCode());self::assertStringContainsString('refused escaping',$error->getMessage());}finally{(new \ReflectionProperty($db,'_connection'))->setValue($db,null);}
    }
    public function testProfiledMysqliSilentErrorDiscardsFailedBenchmark(): void {
        $saved=[];foreach(['profiler','query'] as $name)$saved[$name]=(new \ReflectionProperty(\Profiler::class,$name))->getValue();$mode=(new \mysqli_driver())->report_mode;
        try{\Profiler::reset();\Profiler::init();\mysqli_report(MYSQLI_REPORT_OFF);$db=$this->lifecycleDb('mysqli',['profiling'=>true]);try{$db->query(\DB::SELECT,'SELECT * FROM coverage_missing_profiled_table',false);self::fail('Query must fail');}catch(\Database_Exception $error){self::assertStringContainsString('coverage_missing_profiled_table',$error->getMessage());self::assertNull((new \ReflectionProperty(\Profiler::class,'query'))->getValue());}}
        finally{\mysqli_report($mode);foreach($saved as $name=>$value)(new \ReflectionProperty(\Profiler::class,$name))->setValue(null,$value);}
    }
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function testModernMysqlCompressionAttributeWorksOnSupportedRuntime(): void {
        define('Fuel\Core\PHP_VERSION_ID',80500);$db=$this->lifecycleDb('mysql',['connection'=>['compress'=>true]]);self::assertSame(7,(int)$db->query(\DB::SELECT,'SELECT 7 AS value',false)->get('value'));
    }
}
final class DatabaseLifecycleRow {public $id;}

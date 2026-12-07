<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
require_once __DIR__.'/fixtures/database-lifecycle-fixture.php';
require_once __DIR__.'/fixtures/database-lifecycle-boundaries.php';
final class DatabaseSchemaLifecycleCoverageTest extends TestCase
{
    use DatabaseLifecycleFixture;
    public function testMysqlSchemaLifecycleUsesRealIndexesForeignKeysAndMaintenance(): void {
        $db=$this->lifecycleDb('mysqli');$this->useLifecycleDb($db);$table=$this->lifecycleTable($db);$renamed=$this->lifecycleTable($db,'renamed');$child=$this->lifecycleTable($db,'child');
        \DBUtil::create_table($table,['id'=>['type'=>'int','unsigned'=>true,'auto_increment'=>true],'name'=>['type'=>'varchar','constraint'=>40,'default'=>'initial','comment'=>'fixture column'],'state'=>['type'=>'enum','constraint'=>['new','old']],'amount'=>['type'=>'decimal','constraint'=>'10,2','default'=>0],'optional'=>['type'=>'varchar','constraint'=>20,'null'=>true,'default'=>null]],['id'],false,'InnoDB','utf8mb4_0900_ai_ci');
        self::assertTrue(\DBUtil::table_exists($table));self::assertTrue(\DBUtil::field_exists($table,['id','name']));self::assertFalse(\DBUtil::field_exists($table,'missing'));
        \DBUtil::create_index($table,['name'=>'DESC','state'=>'ASC']);\DBUtil::create_index($table,'amount');
        self::assertContains('name_state',array_column($db->list_indexes($table),'name'));\DBUtil::drop_index($table,'amount');
        \DBUtil::add_fields($table,['first'=>['type'=>'int','default'=>1,'first'=>true],'after_name'=>['type'=>'varchar','constraint'=>12,'after'=>'name','charset'=>'utf8mb4','collate'=>'utf8mb4_0900_ai_ci']]);
        \DBUtil::modify_fields($table,['after_name'=>['name'=>'renamed_column','type'=>'varchar','constraint'=>25,'null'=>true]]);
        self::assertTrue(\DBUtil::field_exists($table,'renamed_column'));\DBUtil::drop_fields($table,'renamed_column');
        \DBUtil::modify_fields($table,['first'=>['name'=>'first_renamed']]);self::assertTrue(\DBUtil::field_exists($table,'first_renamed'));
        \DBUtil::create_table($child,['parent_id'=>['type'=>'int','unsigned'=>true]],[],false,'InnoDB');
        $foreign=['key'=>'parent_id','constraint'=>$child.'_fk','reference'=>['table'=>$table,'column'=>['id']],'on_update'=>'CASCADE','on_delete'=>'CASCADE'];
        self::assertStringContainsString('ON DELETE CASCADE',\DBUtil::process_foreign_keys([$foreign]));\DBUtil::add_foreign_key($child,$foreign);\DBUtil::drop_foreign_key($child,$child.'_fk');
        self::assertTrue(\DBUtil::analyze_table($table));self::assertTrue(\DBUtil::check_table($table));self::assertFalse(\DBUtil::repair_table($table));self::assertFalse(\DBUtil::check_table('coverage_missing_'.bin2hex(random_bytes(6))));
        \DBUtil::optimize_table($table);\DBUtil::truncate_table($table);\DBUtil::rename_table($table,$renamed);self::assertTrue(\DBUtil::table_exists($renamed));\DBUtil::drop_table($renamed);self::assertFalse(\DBUtil::table_exists($renamed));
        self::assertTrue(\DBUtil::database_exists($this->lifecycleConfig('mysqli')['connection']['database']));self::assertFalse(\DBUtil::database_exists('coverage_missing_'.bin2hex(random_bytes(6))));
    }
    public function testPrimaryIndexesCanBeAddedAndDropped(): void {
        $db=$this->lifecycleDb('mysqli');$table=$this->lifecycleTable($db);$db->schema('create_table',[$table,['id'=>['type'=>'int'],'secondary'=>['type'=>'int']],[],false]);
        $db->schema('create_index',[$table,['id'=>'ASC','secondary'],'','PRIMARY']);self::assertCount(2,$db->list_indexes($table,'PRIMARY'));$db->schema('drop_index',[$table,'PRIMARY']);self::assertSame([],$db->list_indexes($table));
    }
    public function testCreateAndDropDatabaseUseOnlyUniqueDisposableNames(): void {
        $db=$this->lifecycleDb('mysqli');$this->useLifecycleDb($db);$database='coverage_lifecycle_'.bin2hex(random_bytes(10));$created=false;
        try{\DBUtil::create_database($database,'utf8mb4',false);$created=true;self::assertTrue(\DBUtil::database_exists($database));}
        catch(\Database_Exception $error){self::assertStringContainsString($database,$error->getMessage());}
        finally{if($created)\DBUtil::drop_database($database);}
        if(!$created){try{\DBUtil::drop_database($database);self::fail('A missing database cannot be dropped');}catch(\Database_Exception $error){self::assertStringContainsString($database,$error->getMessage());}}
    }
    public static function portableEngines(): array {return [['sqlite'],['pgsql']];}
    #[DataProvider('portableEngines')]
    public function testPortableSchemasApplyDefaultsCollationsPrimaryKeysAndForeignKeys(string $engine): void {
        $db=$this->lifecycleDb($engine);$this->useLifecycleDb($db);$table=$this->lifecycleTable($db);$child=$this->lifecycleTable($db,'child');
        \DBUtil::create_table($table,['id'=>['type'=>'integer','primary_key'=>true,'unsigned'=>true],'label'=>['type'=>'varchar','constraint'=>30,'default'=>'default','collate'=>$engine==='sqlite'?'NOCASE':'C'],'nullable'=>['type'=>'text','null'=>true,'default'=>null]],[],false);
        $db->insert($table)->set(['id'=>1])->execute();self::assertSame('default',$db->select(['label'])->from($table)->execute()->get('label'));
        \DBUtil::create_table($child,['parent_id'=>['type'=>'integer']],[],false,false,null,[['key'=>'parent_id','constraint'=>$child.'_fk','reference'=>['table'=>$table,'column'=>'id']]]);
        self::assertTrue(\DBUtil::field_exists($table,['id','label']));self::assertFalse(\DBUtil::field_exists($table,['absent']));
        self::assertTrue(\DBUtil::database_exists($engine==='sqlite'?'main':LifecycleServiceEnvironment::parameters($this->lifecycleConfig($engine)['connection']['dsn'])['dbname']));self::assertFalse(\DBUtil::database_exists('coverage_absent_'.bin2hex(random_bytes(6))));
        if($engine==='pgsql')\DBUtil::drop_foreign_key($child,$child.'_fk');
    }
    public static function invalidPortableDefinitions(): array {
        $cases=[];foreach(['sqlite','pgsql'] as $engine)foreach([['type'=>'text','auto_increment'=>true],['type'=>'varchar','constraint'=>'invalid'],['type'=>'varchar','constraint'=>20,'unsigned'=>true],['type'=>'invalid;sql'],['type'=>'int','comment'=>'unsupported']] as $field)$cases[]=[$engine,$field];return $cases;
    }
    #[DataProvider('invalidPortableDefinitions')]
    public function testPortableFieldValidationRejectsUnsupportedDefinitions(string $engine,array $field): void {
        $db=$this->lifecycleDb($engine);$table=$this->lifecycleTable($db);$this->expectException(\LogicException::class);try{$db->schema('create_table',[$table,['invalid'=>$field]]);}catch(\InvalidArgumentException $error){throw new \LogicException($error->getMessage(),0,$error);}
    }
    public static function unsupportedPortableOperations(): array {
        $cases=[];foreach(['sqlite','pgsql'] as $engine)foreach([['create_table',['unused',['id'=>['type'=>'integer']],[],true,'InnoDB']],['create_index',['unused',['id'],'','FULLTEXT']],['drop_index',['unused','PRIMARY']],['create_database',['unused']],['table_maintenance',['ANALYZE TABLE','unused']]] as [$method,$args])$cases[]=[$engine,$method,$args];foreach(['drop_database','add_foreign_key','drop_foreign_key'] as $method)$cases[]=['sqlite',$method,['unused',[]]];return $cases;
    }
    #[DataProvider('unsupportedPortableOperations')]
    public function testPortableUnsupportedOperationsFailBeforeChangingSchema(string $engine,string $method,array $args): void {
        $db=$this->lifecycleDb($engine);$this->expectException(\LogicException::class);$db->schema($method,$args);
    }
    public function testInvalidForeignKeyDefinitionsAreRejectedAndSelectedConnectionIsValidated(): void {
        $db=$this->lifecycleDb('mysqli');$this->useLifecycleDb($db);
        foreach([false,[[]],[['key'=>'parent']],[['key'=>'parent','reference'=>['table'=>'missing']]]] as $keys){try{\DBUtil::process_foreign_keys($keys);self::fail('Invalid foreign key must fail');}catch(\Database_Exception $error){self::assertStringContainsString('Foreign keys',$error->getMessage());}}
        $this->expectException(\InvalidArgumentException::class);\DBUtil::add_foreign_key('unused',false);
    }
    public function testCompositeReferencedColumnsAreQuotedIndividuallyAndEnforcedByMysql(): void {
        $db=$this->lifecycleDb('mysqli');$this->useLifecycleDb($db);$parent=$this->lifecycleTable($db,'parent');$child=$this->lifecycleTable($db,'child');
        \DBUtil::create_table($parent,['first'=>['type'=>'int'],'second'=>['type'=>'int']],['first','second'],false,'InnoDB');
        \DBUtil::create_table($child,['ref_one'=>['type'=>'int'],'ref_two'=>['type'=>'int']],[],false,'InnoDB');
        $key=['key'=>\DB::expr('`ref_one`, `ref_two`'),'constraint'=>$child.'_fk','reference'=>['table'=>$parent,'column'=>['first','second']]];
        self::assertStringContainsString('REFERENCES `'.$parent.'` (`first`, `second`)',\DBUtil::process_foreign_keys([$key]));\DBUtil::add_foreign_key($child,$key);
        $db->insert($parent)->set(['first'=>1,'second'=>2])->execute();$db->insert($child)->set(['ref_one'=>1,'ref_two'=>2])->execute();self::assertSame(1,(int)$db->count_records($child));
        $this->expectException(\Database_Exception::class);$db->insert($child)->set(['ref_one'=>9,'ref_two'=>9])->execute();
    }
    public function testSchemaExistenceChecksRethrowConnectionFailures(): void {
        foreach(['table_exists'=>['unused'],'field_exists'=>['unused','id']] as $operation=>$args){$db=$this->lifecycleDb('mysqli',['connection'=>['password'=>'coverage-invalid-password']]);try{$db->schema($operation,$args);self::fail('Disconnected schema checks must rethrow');}catch(\Database_Exception $error){self::assertFalse($db->has_connection());}}
    }
    public function testSchemaConnectionSelectionRejectsNonStringValues(): void {
        $this->expectException(\FuelException::class);\DBUtil::set_connection(new \stdClass());
    }
    public function testAdditionalMysqlIndexesAndInlinePrimaryFieldDefinitions(): void {
        $db=$this->lifecycleDb('mysqli');$table=$this->lifecycleTable($db);$db->schema('create_table',[$table,['id'=>['type'=>'int','primary_key'=>true],'name'=>['type'=>'varchar','constraint'=>20]]]);
        $db->schema('create_index',[$table,['name'],'']);self::assertContains('name',array_column($db->list_indexes($table),'name'));
    }
    public function testSqliteRejectsConflictingAutoIncrementColumns(): void {
        $db=$this->lifecycleDb('sqlite');$this->expectException(\LogicException::class);$db->schema('create_table',[$this->lifecycleTable($db),['one'=>['type'=>'integer','auto_increment'=>true],'two'=>['type'=>'integer','auto_increment'=>true]]]);
    }
    #[DataProvider('portableEngines')]
    public function testPortableAlterationsAreAtomicAndIntrospectionStaysConsistent(string $engine): void {
        $db=$this->lifecycleDb($engine);$table=$this->lifecycleTable($db);$renamed=$this->lifecycleTable($db,'renamed');$db->schema('create_table',[$table,['id'=>['type'=>'integer'],'name'=>['type'=>'varchar','constraint'=>30]],['id']]);
        $db->schema('create_index',[$table,['name'],'']);$db->schema('drop_index',[$table,'name']);
        $db->schema('alter_fields',['ADD',$table,['extra'=>['type'=>'text','null'=>true]]]);$db->schema('alter_fields',['MODIFY',$table,['extra'=>['name'=>'renamed_extra']]]);self::assertArrayHasKey('renamed_extra',$db->list_columns($table));
        try{$db->schema('alter_fields',['ADD',$table,['transient'=>['type'=>'text','null'=>true],'name'=>['type'=>'text']]]);self::fail('Existing column must fail the entire alteration');}catch(\Database_Exception $error){self::assertFalse($db->schema('field_exists',[$table,'transient']));}
        $db->schema('alter_fields',['DROP',$table,['renamed_extra']]);$db->schema('rename_table',[$table,$renamed]);self::assertSame([$renamed],$db->list_tables($renamed));
        $db->insert($renamed)->set(['id'=>1,'name'=>'test'])->execute();$db->schema('truncate_table',[$renamed]);self::assertSame(0,(int)$db->count_records($renamed));
        try{$db->schema('alter_fields',['MODIFY',$renamed,['name'=>['type'=>'integer']]]);self::fail('Unsupported type alteration must fail');}catch(\LogicException $error){self::assertArrayHasKey('name',$db->list_columns($renamed));}
    }
    #[DataProvider('portableEngines')]
    public function testPortableIdentityReturningAndCatalogMetadataAreConsistent(string $engine): void {
        $db=$this->lifecycleDb($engine);$table=$this->lifecycleTable($db);$db->schema('create_table',[$table,['id'=>['type'=>'integer','auto_increment'=>true],'label'=>['type'=>'varchar','constraint'=>20]],['id']]);
        self::assertTrue($db->schema('table_exists',[$table]));self::assertFalse($db->schema('table_exists',['coverage_missing_'.bin2hex(random_bytes(5))]));
        $result=$db->insert($table,['label'])->values(['first'],['second'])->returning('id')->execute();self::assertSame(1,(int)$result[0]);self::assertSame(2,$result[1]);self::assertSame(['label'],array_keys($db->list_columns($table,'lab%')));
    }
    public static function catalogFailureCases(): array {return [[\Database_MySQL_Schema::class,false],[\Database_MySQL_Schema::class,true],[\Database_SQLite_Schema::class,false],[\Database_SQLite_Schema::class,true]];}
    #[DataProvider('catalogFailureCases')]
    public function testCatalogChecksDistinguishDriverFailureFromDisconnectedAdapter(string $schemaClass,bool $drop): void {
        $db=$this->lifecycleDb('sqlite',['type'=>'lifecyclepdo','charset'=>false,'lifecycle_force_query_failure'=>true,'lifecycle_drop_on_failure'=>$drop]);$schema=new $schemaClass('fixture',$db);
        if($drop){$this->expectException(\Database_Exception::class);$schema->database_exists('main');}else self::assertFalse($schema->database_exists('main'));
    }
    public function testMaintenanceWarningMetadataIsLoggedAtWarningSeverity(): void {
        $db=$this->lifecycleDb('sqlite',['type'=>'lifecyclepdo','charset'=>false,'lifecycle_maintenance_response'=>['type'=>'warning','message'=>'fixture maintenance warning']]);$schema=new \Database_MySQL_Schema('fixture',$db);$logger=\Log::instance();$handlers=$logger->getHandlers();$handler=new \Monolog\Handler\TestHandler();$logger->setHandlers([$handler]);\Config::set('log_threshold',\Fuel::L_ALL);
        try{self::assertFalse($schema->table_maintenance('CHECK TABLE','fixture'));self::assertTrue($handler->hasWarningRecords());self::assertStringContainsString('fixture maintenance warning',$handler->getRecords()[0]->message);}finally{$logger->setHandlers($handlers);}
    }
    public function testSqliteBuildersCompileNamedConnectionsAndRejectOrderingAndJoins(): void {
        $db=$this->lifecycleDb('sqlite');$table=$this->lifecycleTable($db);$db->schema('create_table',[$table,['id'=>['type'=>'integer']],['id']]);$db->insert($table)->set(['id'=>1])->execute();
        $update=(new \Database_SQLite_Builder_Update($table))->set(['id'=>2])->where('id',1);self::assertSame(1,$db->query(\DB::UPDATE,$update->compile((string)$db),false));
        $delete=(new \Database_SQLite_Builder_Delete($table))->where('id',2);self::assertSame(1,$db->query(\DB::DELETE,$delete->compile((string)$db),false));
        foreach([(new \Database_SQLite_Builder_Update($table))->set(['id'=>3])->order_by('id'),(new \Database_SQLite_Builder_Update($table))->set(['id'=>3])->join('unsupported'),(new \Database_SQLite_Builder_Delete($table))->order_by('id')] as $builder){try{$builder->compile($db);self::fail('Unsupported operation must fail');}catch(\LogicException $error){self::assertStringContainsString('do not support',$error->getMessage());}}
    }
}

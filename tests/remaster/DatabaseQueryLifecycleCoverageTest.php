<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
final class DatabaseQueryLifecycleCoverageTest extends TestCase
{
    private array $state;
    private string $name;
    private mixed $db;
    private int $queryCount;
    protected function setUp(): void
    {
        \Config::load('db',true);
        foreach (['items','itemcache'] as $key) $this->state[$key]=(new \ReflectionProperty(\Config::class,$key))->getValue();
        $this->queryCount=\DB::$query_count; $this->name='query_lifecycle_'.bin2hex(random_bytes(6));
        \Config::set('db.'.$this->name,['type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:']]);
        \Config::set('db.active',$this->name); $this->db=\DB::instance($this->name);
        $this->db->query(0,'CREATE TABLE items (id INTEGER PRIMARY KEY, amount INTEGER, label TEXT)',false);
        $this->db->query(0,"INSERT INTO items VALUES (1,10,'one'),(2,20,'two'),(3,30,'three')",false);
    }
    protected function tearDown(): void
    {
        $this->db->disconnect(); unset(\Database_Connection::$instances[$this->name]);
        foreach ($this->state as $key=>$value) (new \ReflectionProperty(\Config::class,$key))->setValue(null,$value);
        \DB::$query_count=$this->queryCount;
    }
    private function sql(string $sql): string { return str_replace('"','`',$sql); }
    public function testInitialAndNestedJoinGroupsRetainBalancedParentheses(): void
    {
        $query=\DB::select('i.id')->from(['items','i'])->join(['items','other'],'inner')
            ->on_open()->on_open()->on('i.id','=','other.id')->and_on('other.amount','>',\DB::expr('0'))->on_close()
            ->or_on('i.id','=',\DB::expr('99'))->on_close()->order_by('i.id');
        self::assertSame([1,2,3],array_map('intval',array_column($query->execute($this->db)->as_array(),'id')));
        self::assertSame('SELECT `i`.`id` FROM `items` AS `i` INNER JOIN `items` AS `other` ON (((`i`.`id` = `other`.`id` AND `other`.`amount` > 0) OR `i`.`id` = 99)) ORDER BY `i`.`id`',$this->sql($query->compile($this->db)));
    }
    public function testGroupedConditionsParametersAndHavingExecuteOnRealRows(): void
    {
        $query=\DB::select('id')->from('items')->where(function($q){$q->where(['label'=>'one',['amount','between',[':min',':max']]])->or_where(function($q){$q->or_where(['label'=>'two',['id','=',2]]);});})
            ->parameters([':min'=>5,':max'=>15])->order_by('id');
        self::assertSame([1,2],array_map('intval',array_column($query->execute($this->db)->as_array(),'id')));
        self::assertSame('SELECT `id` FROM `items` WHERE (`label` = \'one\' AND `amount` BETWEEN 5 AND 15 OR (`label` = \'two\' OR `id` = 2)) ORDER BY `id`',$this->sql($query->compile($this->db)));
        $q=\DB::select(\DB::expr('COUNT(*) AS total'))->from('items')->having(function($q){$q->having('total',3);})->or_having(function($q){$q->or_having('total',99);})->having_open()->and_having('total','>=',1)->having_close();
        self::assertSame(3,(int)$q->execute($this->db)->get('total'));
        self::assertStringContainsString('HAVING (total = 3) OR (total = 99) AND (total >= 1)',str_replace('`','',$this->sql($q->compile($this->db))));
        $q=\DB::select()->from('items')->where_open()->where('label','=',null)->or_where('amount','!=',null)->where_close()->or_where_open()->where(\DB::expr('id = 999'))->or_where_close();
        self::assertCount(3,$q->execute($this->db));
    }
    public function testSelectGroupingJoinAliasesAndResetCompilePrecisely(): void
    {
        $q=(new \Database_Query_Builder_Select('i.id'))->distinct()->select_array([['i.label','name']])->from(['items','i'])->join(['items','other'],'left')->on('i.id','=','other.id')->and_on('other.amount','>=',\DB::expr('0'))->or_on('other.id','is',null)->group_by(['i.id'],'i.label')->having('i.id','>',0)->order_by('i.id','asc')->limit(2)->offset(1);
        self::assertSame([2,3],array_map('intval',array_column($q->execute($this->db)->as_array(),'id')));
        self::assertStringContainsString('GROUP BY `i`.`label`, `i`.`id`',$this->sql($q->compile($this->db)));
        self::assertSame($q,$q->reset()); self::assertSame('SELECT *',$this->sql($q->compile($this->db)));
        $q->select_array(['id'],true)->from('items')->set_connection($this->name); self::assertSame('SELECT `id` FROM `items`',$this->sql((string)$q));
        $join=new \Database_Query_Builder_Join('items'); $join->on('items.id','=','items.id'); self::assertSame('JOIN `items` ON (`items`.`id` = `items`.`id`)',$this->sql($join->compile($this->name)));
        $join->reset(); self::assertSame([], (new \ReflectionProperty($join,'_on'))->getValue($join));
    }
    public function testInsertUpdateDeleteBuildersParametersAndReset(): void
    {
        $insert=(new \Database_Query_Builder_Insert())->table('items')->columns(['id','amount','label'])->values([[4,40,':label'],[5,50,'five']])->param(':label','four');
        self::assertSame("INSERT INTO \"items\" (\"id\", \"amount\", \"label\") VALUES (4, 40, 'four'), (5, 50, 'five')",$insert->compile());
        self::assertSame(['5',2],$insert->execute($this->db));
        $insert->reset()->table('items')->set(['id'=>6,'amount'=>60,'label'=>'six']); self::assertSame(['6',1],$insert->execute($this->db));
        $update=(new \Database_Query_Builder_Update())->table('items')->value('amount',':amount')->param(':amount',42)->where('id',4)->order_by('id','DESC')->limit(1);
        self::assertSame('UPDATE `items` SET `amount` = 42 WHERE `id` = 4 ORDER BY `id` DESC LIMIT 1',$this->sql($update->compile($this->name)));
        $update->reset()->table('items')->set(['amount'=>42])->where('id',4); self::assertSame(1,$update->execute($this->db));
        $update->join('items','inner')->on_open()->on('items.id','=','items.id')->and_on('items.amount','=','items.amount')->or_on('items.id','=','items.id')->on_close();
        self::assertStringContainsString('INNER JOIN `items` ON (',$this->sql($update->compile($this->db)));
        $delete=(new \Database_Query_Builder_Delete())->table('items')->where('id',6)->order_by('id')->limit(1);
        self::assertSame('DELETE FROM `items` WHERE `id` = 6 ORDER BY `id` LIMIT 1',$this->sql($delete->compile($this->name)));
        $delete->reset()->table('items')->where('id',6); self::assertSame(1,$delete->execute($this->db));
    }
    public function testInsertSelectRejectsMixedValuesAndWrongQueryTypes(): void
    {
        $insert=(new \Database_Query_Builder_Insert('items',['id','amount','label']))->select(\DB::select(\DB::expr('7'),\DB::expr('70'),\DB::expr("'seven'"))->set_connection($this->db));
        self::assertSame(['7',1],$insert->execute($this->db));
        try {$insert->values([8,80,'eight']);self::fail('Mixed source accepted');}catch(\FuelException $e){self::assertStringContainsString('cannot be combined',$e->getMessage());}
        try {$insert->select(new \Database_Query('UPDATE items SET amount=1',\DB::UPDATE));self::fail('Wrong query accepted');}catch(\FuelException $e){self::assertStringContainsString('Only SELECT',$e->getMessage());}
        foreach (['','*',false] as $column) {try {$insert->returning($column);self::fail('Invalid column accepted');}catch(\InvalidArgumentException $e){self::assertStringContainsString('one named key',$e->getMessage());}}
    }
    public function testFacadeMetadataQuotingAndTransactionsDelegateToSelectedConnection(): void
    {
        self::assertSame(["'one'",2],\DB::quote(['one',2],$this->name));
        self::assertSame(['"items"','"id"'],\DB::quote_identifier(['items','id'],$this->name));
        self::assertSame(['"items"'],\DB::quote_table(['items'],$this->name));
        self::assertSame('"items"."id"',(string)\DB::identifier('items.id',$this->name));
        self::assertSame("'o''ne'",\DB::escape("o'ne",$this->name)); self::assertSame('items',\DB::table_prefix('items',$this->name));
        self::assertSame(['items'],\DB::list_tables(null,$this->name)); self::assertArrayHasKey('id',\DB::list_columns('items',null,$this->name));
        try {\DB::list_indexes('items',null,$this->name);self::fail('Unsupported index metadata accepted');}catch(\FuelException $e){self::assertStringContainsString('not supported',$e->getMessage());} self::assertSame('int',\DB::datatype('integer',$this->name)['type']);
        self::assertSame(3,\DB::count_records('items',$this->name));
        \DB::select_array(['id'])->from('items')->limit(1)->execute($this->name);
        self::assertStringContainsString('LIMIT 1',\DB::last_query($this->name)); self::assertSame(3,\DB::count_last_query($this->name));
        self::assertIsArray(\DB::error_info($this->name)); \DB::set_charset('utf8',$this->name);
        self::assertTrue(\DB::start_transaction($this->name)); self::assertTrue(\DB::in_transaction($this->name));
        self::assertTrue(\DB::commit_transaction($this->name)); self::assertFalse(\DB::in_transaction($this->name));
        self::assertTrue(\DB::start_transaction($this->name)); self::assertTrue(\DB::rollback_transaction($this->name));
        foreach (['select_array','insert'] as $method) {try {$method==='insert'?\DB::insert('items','bad'):\DB::select_array('bad');self::fail('Wrong columns accepted');}catch(\FuelException $e){self::assertStringContainsString('must be of type array',$e->getMessage());}}
    }
    public function testQueryCachingReturnsStoredRowsAndRespectsPerQueryControls(): void
    {
        $key='database_lifecycle_'.bin2hex(random_bytes(8));
        try {
            $query=\DB::select('label')->from('items')->where('id',1)->cached(60,$key)->caching(true);
            self::assertSame('one',$query->execute($this->db)->get('label'));
            $this->db->query(\DB::UPDATE,"UPDATE items SET label='changed' WHERE id=1",false);
            self::assertSame('one',$query->execute($this->db)->get('label'));
            self::assertSame('changed',$query->caching(false)->execute($this->db)->get('label'));
            self::assertSame('changed',$query->caching('ignored')->execute($this->db)->get('label'));
            self::assertSame('one',$query->caching(null)->execute($this->db)->get('label'));
        } finally {\Cache::delete($key);}
        $key='database_lifecycle_empty_'.bin2hex(random_bytes(8));
        try {self::assertCount(0,\DB::select()->from('items')->where('id',999)->cached(60,$key,false)->execute($this->db));
            try {\Cache::get($key);self::fail('Empty rows unexpectedly cached');} catch (\CacheNotFoundException $e) {self::assertSame('not found',$e->getMessage());}
        } finally {\Cache::delete($key);}
    }
    public function testConnectionQuotingAndConfigurationValidation(): void
    {
        self::assertSame('*',$this->db->quote_identifier('*'));
        self::assertSame('(SELECT 1)',$this->db->quote(new \Database_Query('SELECT 1')));
        self::assertSame('CURRENT_TIMESTAMP',$this->db->quote(\DB::expr('CURRENT_TIMESTAMP')));
        self::assertSame("'fixture'",$this->db->quote(new class {public function __toString(){return 'fixture';}}));
        self::assertSame("(1, 'two')",$this->db->quote([1,'two']));
        self::assertSame('(SELECT 1) AS "alias"',$this->db->quote_table([new \Database_Query('SELECT 1'),'alias']));
        self::assertSame('(SELECT 1)',$this->db->quote_identifier(new \Database_Query('SELECT 1')));
        self::assertSame('"id"',$this->db->quote_identifier(new class {public function __toString(){return 'id';}}));
        self::assertSame('"literal"',$this->db->quote_identifier('"literal"'));
        $config=(new \ReflectionProperty($this->db,'_config'))->getValue($this->db);$config['table_prefix']='p_';(new \ReflectionProperty($this->db,'_config'))->setValue($this->db,$config);
        self::assertSame('"database"."p_items"',$this->db->quote_table('database.items'));
        self::assertSame('"database"."p_schema"."items"',$this->db->quote_table('database.schema.items'));
        self::assertSame('"p_items"."id"',$this->db->quote_identifier('items.id'));
        self::assertSame($this->db,$this->db->caching(false));self::assertFalse($this->db->caching());self::assertSame($this->db,$this->db->caching(true));
        $this->db->last_query=null;self::assertFalse($this->db->count_last_query());$this->db->last_query='UPDATE items SET amount=0';self::assertFalse($this->db->count_last_query());
        $config['table_prefix']='';(new \ReflectionProperty($this->db,'_config'))->setValue($this->db,$config);
        $this->db->last_query='SELECT id FROM items ORDER BY id LIMIT 1 OFFSET 1';self::assertSame(3,$this->db->count_last_query());
        self::assertFalse($this->db->commit_transaction());self::assertFalse($this->db->rollback_transaction());
        foreach ([['readonly'=>'invalid'],['read_after_write'=>'invalid'],[]] as $invalid) {
            $name='bad_database_'.bin2hex(random_bytes(4));
            try {\Database_Connection::instance($name, $invalid ? $invalid+['type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:']] : [],false);self::fail('Invalid configuration accepted');}
            catch (\InvalidArgumentException|\FuelException $e){self::assertNotSame('',$e->getMessage());}
            finally {unset(\Database_Connection::$instances[$name]);}
        }
    }
    public function testCustomConnectionMustProvideAConcreteSchema(): void
    {
        require_once __DIR__.'/fixtures/database-generic-lifecycle.php';
        $this->expectException(\Error::class);
        $this->expectExceptionMessage('Cannot instantiate abstract class Fuel\\Core\\Database_Schema');
        new DatabaseGenericLifecycleConnection(false);
    }
    public function testAbstractConnectionExtensionWithoutSavepointsRetainsTransactionState(): void
    {
        require_once __DIR__.'/fixtures/database-generic-lifecycle.php';
        $db=new DatabaseGenericLifecycleConnection;
        $db->rejectBegin=true;self::assertFalse($db->start_transaction());self::assertFalse($db->in_transaction());
        $db->rejectBegin=false;self::assertTrue($db->start_transaction());self::assertTrue($db->start_transaction());self::assertTrue($db->commit_transaction());self::assertTrue($db->start_transaction());self::assertTrue($db->rollback_transaction(false));self::assertTrue($db->commit_transaction());self::assertFalse($db->in_transaction());
        try {$db->insert('items','invalid');self::fail('Invalid columns accepted');}catch(\FuelException $e){self::assertStringContainsString('must be of type array',$e->getMessage());}
        try {(new \Database_Query_Builder_Insert('items',['id']))->values([1])->returning('id')->compile($db);self::fail('Unsupported returning accepted');}catch(\LogicException $e){self::assertStringContainsString('PostgreSQL and SQLite',$e->getMessage());}
    }
    public function testSubqueryJoinsAndNamedParametersCompileAndExecute(): void
    {
        $sub=\DB::select('id')->from('items')->where('id','>',1)->set_connection($this->db);
        $query=\DB::select('i.id')->from(['items','i'])->join([$sub,'sub'],'inner')->on('i.id','=','sub.id')->where('i.id','=',':id')->param(':id',2)->or_where('i.id',99);
        self::assertSame([2],array_map('intval',array_column($query->execute($this->db)->as_array(),'id')));
        self::assertSame('SELECT 1',(new \Database_Query('SELECT 1'))->compile($this->name));
        self::assertSame(1,(new \Database_Query('SELECT 1 AS value',\DB::SELECT))->use_read_replica($this->db)->execute()->get('value'));
    }
    public function testRawQueryBindingTypeInferenceAndObjectResults(): void
    {
        $id=1; $query=\DB::query(' SELECT :id AS id, :label AS label ')->bind(':id',$id)->parameters([':label'=>'bound'])->set_connection($this->name);
        $id=2; self::assertSame("SELECT 2 AS id, 'bound' AS label",$query->compile());
        self::assertSame(2,$query->as_object()->execute()->get('id')); self::assertSame(\DB::SELECT,$query->type());
        self::assertSame(['id'=>2,'label'=>'bound'],$query->as_assoc()->execute()->current());
        foreach (['INSERT INTO items VALUES (8,80,\'eight\')'=>\DB::INSERT,'UPDATE items SET amount=81 WHERE id=8'=>\DB::UPDATE,'DELETE FROM items WHERE id=8'=>\DB::DELETE,'CREATE TABLE other (id INTEGER)'=>0] as $sql=>$type) {$q=new \Database_Query($sql);$q->execute($this->db);self::assertSame($type,$q->type());}
        self::assertSame('unavailable compile', (string)new DatabaseQueryFailureFixture(''));
        try {(new \Database_Query('DELETE FROM items',\DB::DELETE))->use_read_replica($this->db);self::fail('Write routed to replica');}catch(\LogicException $e){self::assertStringContainsString('SELECT',$e->getMessage());}
        self::assertSame('NOW()',\DB::expr('NOW()')->value()); self::assertSame('NOW()', (string)\DB::expr('NOW()'));
    }
}
final class DatabaseQueryFailureFixture extends \Database_Query {public function compile($db=null){throw new \RuntimeException('unavailable compile');}}

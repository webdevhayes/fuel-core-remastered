<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/fixtures/network_capability_lifecycle_assertions.php';

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MongoDriverLifecycleCoverageTest extends TestCase
{
    use NetworkCapabilityLifecycleAssertions;
    private \Fuel\Core\Mongo_Db $driver;
    private \MongoLifecycleDatabase $database;
    private \MongoLifecycleCollection $collection;
    protected function setUp(): void
    {
        require __DIR__.'/fixtures/mongo_lifecycle_boundary.php';
        $this->driver=new \Mongo_Db(['hostname'=>'localhost','database'=>'lifecycle']);
        $this->database=\MongoClient::$clients[0]->databases['lifecycle'];
        $this->collection=$this->database->people;
    }
    public function testConnectionOptionsAndCredentialsArePassedToLegacyClient(): void
    {
        $driver=new \Mongo_Db(['hostname'=>'db.example.test','port'=>27018,'database'=>'users','username'=>'reader','password'=>'secret','persistent'=>true,'replicaset'=>'replica','readPreference'=>'secondary']);
        $client=\MongoClient::$clients[1];
        self::assertSame('mongodb://reader:secret@db.example.test:27018/users',$client->connectionString);
        self::assertSame(['connect'=>true,'persist'=>'fuel_mongo_persist','replicaSet'=>'replica','readPreference'=>'secondary'],$client->options);
        self::assertInstanceOf(\Fuel\Core\Mongo_Db::class,$driver);
        self::assertSame('mongodb://localhost/lifecycle',\MongoClient::$clients[0]->connectionString);
    }
    public function testQuerySelectorsProjectionSortAndPaginationReachCursorAndReset(): void
    {
        $driver=$this->driver;
        $driver->select(['name','age'],'ignored')->where(['active'=>true])->or_where(['role'=>'reader'])->or_where(['city'=>'London'])->where_in('tags',['a','b'])->where_in_all('all',['x'])->where_not_in('none',['z'])->where_gt('age',18)->where_lte('age',65)->where_gte('score',10)->where_lt('score',20)->where_between('range',2,8)->where_between_ne('exclusive',3,7)->where_ne('status','deleted')->order_by(['age'=>'DESC','name'=>'asc','other'=>false])->limit('5')->offset('2');
        $cursor=$driver->get_cursor('people');
        self::assertSame(['limit'=>5,'skip'=>2,'sort'=>['age'=>-1,'name'=>1,'other'=>-1]],$cursor->options);
        self::assertSame(['find',[[
            'active'=>true,'$or'=>[['role'=>'reader'],['city'=>'London']],
            'tags'=>['$in'=>['a','b']],'all'=>['$all'=>['x']],'none'=>['$nin'=>['z']],
            'age'=>['$gt'=>18,'$lte'=>65],'score'=>['$gte'=>10,'$lt'=>20],
            'range'=>['$gte'=>2,'$lte'=>8],'exclusive'=>['$gt'=>3,'$lt'=>7],'status'=>['$ne'=>'deleted'],
        ],['name'=>1,'age'=>1]]],$this->collection->calls[0]);
        self::assertSame([],$driver->wheres);
        $driver->get_cursor('people');
        self::assertSame(['find',[[],[]]],$this->collection->calls[1]);
        self::assertSame(['limit'=>999999,'skip'=>0,'sort'=>[]],$this->collection->cursor->options);
    }
    public function testGeospatialNearSelectorReachesDatabaseQuery(): void
    {
        $this->driver->where_near('location',[51.5,-0.1])->get('people');
        self::assertSame(['location'=>['$near'=>[51.5,-0.1]]],$this->collection->calls[0][1][0]);
    }
    public function testExclusionsRegexAndIgnoredPaginationValues(): void
    {
        $driver=$this->driver;
        $driver->select([], 'secret')->like(' name ',' A.B ','im')->or_where([])->limit(null)->limit(0)->offset(null)->offset(-1)->get('people');
        [$where,$select]=$this->collection->calls[0][1];
        self::assertSame(['secret'=>0],$select);
        self::assertInstanceOf(\MongoRegex::class,$where['name']);
        self::assertSame('/^A\\.B$/im',$where['name']->regex);
        $driver->like('name','Ada','i',true,true)->get('people');
        self::assertSame('/Ada/i',$this->collection->calls[1][1][0]['name']->regex);
        self::assertSame(999999,$this->collection->cursor->options['limit']);
    }
    public function testReadFindOneCountAndWhereConvenienceReturnBackendResults(): void
    {
        self::assertSame($this->collection->documents,$this->driver->get_where('people',['active'=>true],1));
        self::assertSame(['active'=>true],$this->collection->calls[0][1][0]);
        self::assertSame(1,$this->collection->cursor->options['limit']);
        self::assertSame(['_id'=>1,'name'=>'Ada'],$this->driver->where(['_id'=>1])->get_one('people'));
        self::assertSame([],$this->driver->wheres);
        self::assertSame(2,$this->driver->count('people'));
        self::assertSame(1,$this->driver->offset(1)->limit(1)->count('people',true));
        self::assertTrue($this->collection->cursor->options['foundOnly']);
        $this->collection->documents=[];
        self::assertSame([],$this->driver->get('people'));
        self::assertNull($this->driver->get_one('people'));
    }
    public function testMutationsPassDurabilityLiteralAndSingleDocumentOptions(): void
    {
        self::assertSame(91,$this->driver->insert('people',['name'=>'Ada']));
        self::assertSame(['insert',[['name'=>'Ada'],['fsync'=>true]]],$this->collection->calls[0]);
        $this->collection->assignId=false;
        self::assertFalse($this->driver->insert('people',['name'=>'Grace']));
        self::assertTrue($this->driver->where(['_id'=>1])->update('people',['name'=>'Ada'],['upsert'=>true]));
        self::assertSame(['update',[['_id'=>1],['$set'=>['name'=>'Ada']],['upsert'=>true,'fsync'=>true,'multiple'=>false]]],$this->collection->calls[2]);
        self::assertTrue($this->driver->where(['_id'=>2])->update('people',['$inc'=>['count'=>1]],[],true));
        self::assertSame(['$inc'=>['count'=>1]],$this->collection->calls[3][1][1]);
        self::assertTrue($this->driver->where(['active'=>true])->update_all('people',['enabled'=>true]));
        self::assertSame(['fsync'=>true,'multiple'=>true],$this->collection->calls[4][1][2]);
        self::assertTrue($this->driver->update_all('people',['$inc'=>['count'=>1]],true));
        self::assertSame(['$inc'=>['count'=>1]],$this->collection->calls[5][1][1]);
        self::assertTrue($this->driver->where(['_id'=>1])->delete('people'));
        self::assertSame(['remove',[['_id'=>1],['fsync'=>true,'justOne'=>true]]],$this->collection->calls[6]);
        self::assertTrue($this->driver->delete_all('people'));
        self::assertSame(['remove',[[],['fsync'=>true,'justOne'=>false]]],$this->collection->calls[7]);
        self::assertSame([],$this->driver->wheres);
    }
    public function testIndexAndCommandHelpersUseLegacyCollectionContracts(): void
    {
        self::assertSame($this->driver,$this->driver->add_index('people',['name'=>'asc','age'=>'DESC','rank'=>false],['unique'=>true]));
        self::assertSame(['ensureIndex',[['name'=>1,'age'=>-1,'rank'=>-1],['unique'=>true]]],$this->collection->calls[0]);
        self::assertSame($this->driver,$this->driver->remove_index('people',['name'=>1]));
        self::assertSame($this->driver,$this->driver->remove_all_indexes('people'));
        self::assertSame([['name'=>'name_1','key'=>['name'=>1]]],$this->driver->list_indexes('people'));
        self::assertSame($this->collection,$this->driver->get_collection('people'));
        self::assertSame([$this->collection],$this->driver->list_collections(true));
        self::assertSame(['ok'=>1,'query'=>['ping'=>1]],$this->driver->command(['ping'=>1]));
    }
    public function testFactoryCachesNamedConnectionsAndDropHelpersUseThem(): void
    {
        \Config::load('db',true);
        \Config::set('db.mongo.default',['hostname'=>'localhost','database'=>'default']);
        \Config::set('db.mongo.lifecycle',['hostname'=>'localhost','database'=>'lifecycle']);
        $instance=\Mongo_Db::instance('lifecycle');
        self::assertSame($instance,\Mongo_Db::instance('lifecycle'));
        self::assertTrue(\Mongo_Db::drop_db('unused'));
        self::assertTrue(\Mongo_Db::drop_collection('lifecycle','people'));
        self::assertSame(['drop',[]],\MongoClient::$clients[1]->databases['lifecycle']->people->calls[0]);
        $default=\MongoClient::$clients[2];
        $default->unused->failDrop=true;
        try { \Mongo_Db::drop_db('unused'); self::fail('Drop failure must propagate.'); }
        catch(\Fuel\Core\Mongo_DbException $error) { self::assertSame(17,$error->getCode()); }
        \MongoClient::$clients[1]->databases['lifecycle']->people->fail='drop';
        $this->expectException(\Fuel\Core\Mongo_DbException::class);
        \Mongo_Db::drop_collection('lifecycle','people');
    }
    public function testDumpWritesActualJsonForSelectedAndAllCollections(): void
    {
        $directory=FUEL_TEST_TMP.'tmp/mongo-dump/';
        self::assertTrue($this->driver->dump('people',$directory));
        self::assertSame($this->collection->documents,array_values(json_decode(file_get_contents($directory.'people'),true,512,JSON_THROW_ON_ERROR)));
        self::assertTrue($this->driver->dump(null,$directory));
        self::assertTrue($this->driver->dump([],null));
    }
    #[DataProvider('invalidCalls')]
    public function testInvalidArgumentsAreRejectedBeforeBackendMutation(string $method,array $arguments): void
    {
        $this->expectException(\Fuel\Core\Mongo_DbException::class);
        $this->driver->$method(...$arguments);
    }
    public static function invalidCalls(): array
    {
        return [['get',['']],['get_cursor',['']],['get_one',['']],['count',['']],['insert',['',[]]],['insert',['people',[]]],['update',['',[]]],['update',['people',[]]],['update_all',['',[]]],['update_all',['people',[]]],['delete',['']],['delete_all',['']],['add_index',['',[]]],['add_index',['people',[]]],['remove_index',['',[]]],['remove_index',['people',[]]],['remove_all_indexes',['']],['list_indexes',['']],['get_collection',['']],['drop_db',[]],['drop_collection',['','people']],['drop_collection',['lifecycle','']]];
    }
    #[DataProvider('failedMutations')]
    public function testBackendExceptionsAreWrappedWithOriginalCode(string $method,array $arguments,string $backend): void
    {
        $this->collection->fail=$backend;
        try { $this->driver->$method(...$arguments); self::fail('Backend failure must be wrapped.'); }
        catch(\Fuel\Core\Mongo_DbException $error) { self::assertSame(23,$error->getCode()); self::assertStringContainsString('failed',$error->getMessage()); }
    }
    public static function failedMutations(): array { return [['insert',['people',['name'=>'Ada']],'insert'],['update',['people',['name'=>'Ada']],'update'],['update_all',['people',['name'=>'Ada']],'update'],['delete',['people'],'remove'],['delete_all',['people'],'remove']]; }
    public function testIndexAndCommandFailuresAreReported(): void
    {
        $this->collection->indexResult=false;
        foreach(['add_index','remove_index'] as $method) {
            try { $this->driver->$method('people',['name'=>1]); self::fail('Failed index must be reported.'); }
            catch(\Fuel\Core\Mongo_DbException $error) { self::assertStringContainsString('error occurred',$error->getMessage()); }
        }
        $this->database->failCommand=true;
        try { $this->driver->command(['ping'=>1]); self::fail('Failed command must be reported.'); }
        catch(\Fuel\Core\Mongo_DbException $error) { self::assertSame(19,$error->getCode()); }
    }
    public function testConnectionValidationAndErrorsPreserveFailureCodes(): void
    {
        foreach([[],['hostname'=>'host']] as $settings) {
            try { new \Mongo_Db($settings); self::fail('Missing connection setting must fail.'); }
            catch(\Fuel\Core\Mongo_DbException $error) { self::assertStringContainsString('must be set',$error->getMessage()); }
        }
        try { \Mongo_Db::instance('missing-lifecycle'); self::fail('Missing group must fail.'); }
        catch(\Fuel\Core\Mongo_DbException $error) { self::assertSame('Invalid instance name given.',$error->getMessage()); }
        \MongoClient::$fail=true;
        try { new \Mongo_Db(['hostname'=>'host','database'=>'db']); self::fail('Connection failure must be wrapped.'); }
        catch(\Fuel\Core\Mongo_DbException $error) { self::assertSame(13,$error->getCode()); self::assertStringContainsString('Connection refused',$error->getMessage()); }
    }
    public function testProfilingUsesRealProfilerAndPreservesResults(): void
    {
        \Profiler::init();
        $driver=new \Mongo_Db(['hostname'=>'localhost','database'=>'profile','profiling'=>true]);
        self::assertCount(2,$driver->get('people'));
        self::assertSame(['_id'=>1,'name'=>'Ada'],$driver->get_one('people'));
        self::assertSame(2,$driver->count('people'));
        self::assertSame(91,$driver->insert('people',['name'=>'New']));
        self::assertTrue($driver->update('people',['name'=>'Changed']));
        self::assertTrue($driver->update_all('people',['name'=>'Changed']));
        self::assertTrue($driver->delete('people'));
        self::assertTrue($driver->delete_all('people'));
        $profiler=(new \ReflectionProperty(\Profiler::class,'profiler'))->getValue();
        self::assertSame(8,$profiler->queryCount);
        self::assertStringContainsString('deleteAll',$profiler->queries[7]['sql']);
    }
    public function testMissingLegacyMongoExtensionIsReportedInRealChildRuntime(): void
    {
        $this->assertNetworkCapabilityRuntime('mongo-missing','',[
            'mongo_available'=>false,'exception'=>'Fuel\Core\Mongo_DbException','message'=>'The MongoDB PECL extension has not been installed or enabled',
        ]);
    }    public function testScalarProjectionNameIsNormalizedToAnIncludedField(): void
    {
        $this->driver->select('name')->get('people');
        self::assertSame(['name'=>1],$this->collection->calls[0][1][1]);
    }}

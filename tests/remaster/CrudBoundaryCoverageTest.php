<?php
use PHPUnit\Framework\TestCase;
class CoverageCrudBoundaryRecord extends Model_Crud
{
    protected static $_table_name='coverage_crud_boundaries';
    protected static $_properties=['id','title'];
    protected static $_connection;
    protected static $_write_connection;
    public static function connect($read,$write=null){static::$_connection=$read;static::$_write_connection=$write;}
    public function validateValues(array $data){return $this->run_validation($data);}
}
class CoverageCrudNoInsertIdTransport extends Database_SQLite_Connection
{
    public static function open($name,array $config){return new static($name,$config);}
    public function query($type,$sql,$as_object,$caching=null)
    {
        $result=parent::query($type,$sql,$as_object,$caching);
        if($type===DB::INSERT && str_contains($sql,'coverage_crud_boundaries'))$result[0]=false;
        return $result;
    }
}
final class CrudBoundaryCoverageTest extends TestCase
{
    private $previous;
    private array $databases=[];
    private string $name;
    protected function setUp(): void
    {
        Config::load('db',true);$this->previous=Config::get('db.active');$this->name=$this->database();Config::set('db.active',$this->name);CoverageCrudBoundaryRecord::connect($this->name);
    }
    protected function tearDown(): void
    {
        CoverageCrudBoundaryRecord::connect(null);foreach($this->databases as $name=>$db){$db->disconnect();unset(Database_Connection::$instances[$name]);}Config::set('db.active',$this->previous);
    }
    private function database(bool $withoutId=false): string
    {
        $name='crud-boundary-'.bin2hex(random_bytes(5));$config=['type'=>'sqlite','connection'=>['dsn'=>'sqlite::memory:'],'identifier'=>'"','charset'=>null,'profiling'=>false];
        $db=$withoutId?CoverageCrudNoInsertIdTransport::open($name,$config):Database_Connection::instance($name,$config);
        Database_Connection::$instances[$name]=$db;$this->databases[$name]=$db;$db->query(DB::UPDATE,'CREATE TABLE coverage_crud_boundaries (id INTEGER PRIMARY KEY,title TEXT)',false);return $name;
    }
    public function testCompoundAndClosureFindOneConditionsScalarOrderingAndObjectConnections(): void
    {
        foreach(['alpha','beta'] as $title)CoverageCrudBoundaryRecord::forge(['title'=>$title])->save();
        self::assertSame('alpha',CoverageCrudBoundaryRecord::find_one_by([['title','=','alpha']])->title);
        self::assertSame('beta',CoverageCrudBoundaryRecord::find_one_by(static fn($query)=>$query->where('title','beta'))->title);
        self::assertSame('alpha',CoverageCrudBoundaryRecord::find(['order_by'=>'title'])[0]->title);
        CoverageCrudBoundaryRecord::connect($this->databases[$this->name]);self::assertSame(2,CoverageCrudBoundaryRecord::count('id',false));
        self::assertFalse(CoverageCrudBoundaryRecord::count('id',false,static fn($query)=>$query->where('id','>',0)->having(DB::expr('COUNT(*)'),'>',99)));
    }
    public function testWritesCanUseADifferentDatabaseAndExplicitPrimaryKeysSurviveMissingInsertIds(): void
    {
        $write=$this->database(true);CoverageCrudBoundaryRecord::connect($this->name,$write);
        $record=CoverageCrudBoundaryRecord::forge(['title'=>'explicit id']);$record->id=42;$record->is_new(true);
        self::assertSame([42,1],$record->save());self::assertSame(42,$record->id);self::assertFalse($record->is_new());
        self::assertSame('explicit id',$this->databases[$write]->query(DB::SELECT,'SELECT title FROM coverage_crud_boundaries WHERE id=42',false)->get('title'));
        self::assertSame(0,CoverageCrudBoundaryRecord::count());
    }
    public function testProtectedValidationExtensionAcceptsModelsWithoutRules(): void
    {
        $model=CoverageCrudBoundaryRecord::forge(['title'=>'no rules']);self::assertTrue($model->validateValues(['title'=>'no rules']));self::assertSame(['1',1],$model->save());
    }
}

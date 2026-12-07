<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
require_once __DIR__.'/fixtures/lifecycle-service-environment.php';
final class DatabaseResultLifecycleCoverageTest extends TestCase
{
    public function testPdoCachedMaterializationObjectModesAndReadOnlyOffsets(): void
    {
        $pdo=new \PDO('sqlite::memory:');
        foreach ([false,true,DatabaseResultRowFixture::class,new DatabaseResultRowFixture] as $mode) {
            $result=new \Database_PDO_Cached($pdo->query("SELECT 1 AS id, '<one>' AS label UNION ALL SELECT 2, 'two'"),'fixture query',$mode);
            self::assertSame($result,$result->cached()); self::assertCount(2,$result);
            self::assertTrue($result->seek(1)); self::assertSame(1,$result->key());
            self::assertFalse($result->seek(99)); self::assertFalse($result[99]);
            $row=$result[0]; self::assertSame('<one>',is_array($row)?$row['label']:$row->label);
            self::assertSame(['<one>','two'],$result->as_array(null,'label'));
            self::assertSame([1=>'<one>',2=>'two'],$result->as_array('id','label'));
            self::assertCount(2,$result->as_array('id'));
            self::assertSame('<one>',$result->get('label')); self::assertSame('fallback',$result->get('missing',fn()=>'fallback'));
            foreach (['set','unset'] as $action) {try {$action==='set'?$result[0]=[]: $result->offsetUnset(0);self::fail('Mutable result');}catch(\FuelException $e){self::assertSame('Database results are read-only',$e->getMessage());}}
            self::assertFalse($result->sanitized()); $result->sanitize(); self::assertTrue($result->sanitized());
            self::assertSame('&lt;one&gt;',$result->get('label')); $result->unsanitize(); self::assertFalse($result->sanitized());
        }
        try {new \Database_PDO_Cached(false,'invalid');self::fail('Invalid native result accepted');} catch (\FuelException $e){self::assertStringContainsString('requires database results',$e->getMessage());}
    }
    public function testMysqliCachedNativeObjectModesAndCursorGuards(): void
    {
        $connection=LifecycleServiceEnvironment::mysql();$native=new \mysqli($connection['hostname'],$connection['username'],$connection['password'],$connection['database'],$connection['port'],$connection['socket']?:null);
        try {
            foreach ([false,true,DatabaseResultRowFixture::class] as $mode) {
                $result=new \Database_MySQLi_Cached($native->query("SELECT 1 AS id, '<one>' AS label UNION ALL SELECT 2,'two'"),'fixture',$mode);
                self::assertSame($result,$result->cached());self::assertSame(['<one>','two'],$result->as_array(null,'label'));
                self::assertTrue($result->seek(1));self::assertFalse($result->seek(99));self::assertFalse($result[99]);
                $row=$result[0];self::assertSame('<one>',is_array($row)?$row['label']:$row->label);
                self::assertSame(1,$result->key());self::assertNotNull($result->current());
                foreach (['set','unset'] as $action) {try {$action==='set'?$result[0]=[]:$result->offsetUnset(0);self::fail('Mutable result');}catch(\FuelException $e){self::assertSame('Database results are read-only',$e->getMessage());}}
            }
            $result=new \Database_MySQLi_Result($native->query('SELECT 1 AS id'),'fixture',false);$result->close();
            try{$result->cached();self::fail('Closed cursor materialized');}catch(\Database_Exception $e){self::assertStringContainsString('closed before',$e->getMessage());}
            try{$result->rewind();self::fail('Closed cursor rewound');}catch(\Database_Exception $e){self::assertStringContainsString('closed database result',$e->getMessage());}
            try{new \Database_MySQLi_Cached(false,'invalid');self::fail('Invalid native result accepted');}catch(\FuelException $e){self::assertStringContainsString('requires database results',$e->getMessage());}
        } finally {$native->close();}
    }
    public function testPdoCursorFailureAndRewindPreserveActualNativeErrors(): void
    {
        $pdo=new \PDO('sqlite::memory:');
        $closed=new \Database_PDO_Result($pdo->query('SELECT 1'),'fixture',false);$closed->close();
        try{$closed->rewind();self::fail('Closed cursor rewound');}catch(\Database_Exception $e){self::assertStringContainsString('closed database result',$e->getMessage());}
        $result=new DatabasePdoFetchProbe($pdo->query('SELECT 1'),'fixture',false);
        $result->current();$result->next();self::assertNull($result->fetchAgain());
        $statement=new DatabasePdoFailingStatement($pdo->query('SELECT 1'));
        $result=new \Database_PDO_Result($statement,'fixture',false);
        try{$result->current();self::fail('Failed fetch treated as EOF');}catch(\Database_Exception $e){self::assertSame('Failed to fetch a row from a PDO result: HY000',$e->getMessage());}
        self::assertTrue($statement->closed);self::assertFalse($result->valid());
    }
    public function testStreamingCloseAndSanitizationFailureReleaseCursor(): void
    {
        $pdo=new \PDO('sqlite::memory:');
        $result=new \Database_PDO_Result($pdo->query("SELECT '<one>' AS label"),'fixture',false);
        $result->close(); self::assertNull($result->next());
        try {$result->cached();self::fail('Closed cursor materialized');}catch(\Database_Exception $e){self::assertStringContainsString('closed before',$e->getMessage());}
        $items=(new \ReflectionProperty(\Config::class,'items'))->getValue();$cache=(new \ReflectionProperty(\Config::class,'itemcache'))->getValue();
        try {
            \Config::set('security.output_filter',[function($value){throw new \RuntimeException('sanitization failure');}]);
            $result=new \Database_PDO_Result($pdo->query('SELECT 1 AS id'),'fixture',false); $result->sanitize();
            try {$result->next();self::fail('Sanitizer failure swallowed');}catch(\RuntimeException $e){self::assertSame('sanitization failure',$e->getMessage());}
            self::assertFalse($result->valid()); self::assertNull($result->next());
        } finally {(new \ReflectionProperty(\Config::class,'items'))->setValue(null,$items);(new \ReflectionProperty(\Config::class,'itemcache'))->setValue(null,$cache);}
    }
}
final class DatabaseResultRowFixture {public mixed $id=null;public mixed $label=null;}
final class DatabasePdoFetchProbe extends \Database_PDO_Result {public function fetchAgain(){return parent::_fetch_row();}}
final class DatabasePdoFailingStatement
{
    public bool $closed=false;
    public function __construct(private \PDOStatement $native){}
    public function fetch($mode){return false;}
    public function errorCode(){return 'HY000';}
    public function closeCursor(){$this->closed=true;return $this->native->closeCursor();}
}
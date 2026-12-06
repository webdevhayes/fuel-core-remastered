<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class DatabaseTsqlLifecycleCoverageTest extends TestCase
{
    private function connection(string $driver='sqlsrv',string $prefix=''): mixed
    {
        require_once __DIR__.'/fixtures/database-tsql-boundaries.php';
        $class=$driver==='sqlsrv'?DatabaseSqlsrvBoundaryConnection::class:DatabaseDblibBoundaryConnection::class;
        return new $class('tsql_lifecycle_'.bin2hex(random_bytes(5)),['type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:'],'table_prefix'=>$prefix]);
    }
    public function testSqlsrvDefaultSelectIncludesWildcard(): void
    {
        $db=$this->connection(); self::assertSame('SELECT * FROM items',$db->select()->from('items')->compile());
    }
    public function testSqlsrvBuildersRenderDialectLimitGroupsAndDelete(): void
    {
        $db=$this->connection();
        $query=$db->select(['items.id'])->distinct()->from('items')->join('other','left')->on('items.id','=','other.id')->where('items.id','>',1)->group_by('items.id')->having('items.id','>',1)->order_by('items.id')->limit(3)->offset(2);
        self::assertSame('SELECT DISTINCT [items].[id] FROM items LEFT JOIN other ON ([items].[id] = [other].[id]) WHERE [items].[id] > 1 GROUP BY [items].[id] HAVING [items].[id] > 1 ORDER BY [items].[id] OFFSET 2 ROWS FETCH NEXT 3 ROWS ONLY',$query->compile());
        self::assertSame('SELECT id FROM items ORDER BY(SELECT NULL) OFFSET 0 ROWS FETCH NEXT 2 ROWS ONLY',$db->select(['id'])->from('items')->limit(2)->compile($db));
        self::assertSame('DELETE FROM items WHERE id = 1 ORDER BY id',$db->delete('items')->where('id',1)->order_by('id')->limit(2)->compile($db));
        self::assertSame('DELETE FROM items',(new \Database_Sqlsrv_Builder_Delete('items'))->compile($this->register($db)));
    }
    private function register($db): string {\Database_Connection::$instances[(string)$db]=$db;return (string)$db;}
    public function testSqlsrvMetadataQuotingCharsetsAndSchemaErrors(): void
    {
        $db=$this->connection('sqlsrv','p_');
        $db->native->rows=[['name'=>'p_items'],['name'=>'p_other']]; self::assertSame(['p_items','p_other'],$db->list_tables('p_%'));
        self::assertStringContainsString("AND name LIKE 'p_%'",end($db->native->statements));
        $base=['IS_NULLABLE'=>'YES','ORDINAL_POSITION'=>1,'COLLATION_NAME'=>'fixture','CHARACTER_MAXIMUM_LENGTH'=>40];
        $db->native->rows=[['DATA_TYPE'=>'varchar','COLUMN_NAME'=>'label','COLUMN_DEFAULT'=>"('hello')"]+$base,['DATA_TYPE'=>'int','COLUMN_NAME'=>'number','COLUMN_DEFAULT'=>'((42))']+$base,['DATA_TYPE'=>'varchar','COLUMN_NAME'=>'dynamic','COLUMN_DEFAULT'=>'getdate()']+$base];
        $columns=$db->list_columns('p_items','label%');
        self::assertSame('hello',$columns['label']['default']);self::assertSame('42',$columns['number']['default']);self::assertNull($columns['dynamic']['default']);self::assertSame(40,$columns['label']['character_maximum_length']);
        self::assertSame('*',$db->quote_identifier('*'));self::assertSame('[p_items].[id]',$db->quote_identifier('items.id'));
        self::assertSame('id AS alias',$db->quote_identifier(['id','alias']));self::assertSame('COUNT(*)',$db->quote_identifier(\DB::expr('COUNT(*)')));
        self::assertSame('(SELECT 1)',$db->quote_identifier((new \Database_Query('SELECT 1'))->set_connection($db)));
        self::assertSame('id',$db->quote_identifier(new class {public function __toString(){return 'id';}}));self::assertSame('"raw"',$db->quote_identifier('"raw"'));
        foreach (['utf8'=>\PDO::SQLSRV_ENCODING_UTF8,'utf-8'=>\PDO::SQLSRV_ENCODING_UTF8,'system'=>\PDO::SQLSRV_ENCODING_SYSTEM,42=>42,'unknown'=>\PDO::SQLSRV_ENCODING_DEFAULT] as $charset=>$expected){$db->set_charset($charset);self::assertSame($expected,$db->native->attributes[\PDO::SQLSRV_ATTR_ENCODING]);}
        $schema=new \Database_Sqlsrv_Schema('fixture',$db); $db->native->rows=[['dbid'=>1]];self::assertTrue($schema->database_exists('fixture'));
        $db->native->rows=[['dbid'=>null]];self::assertFalse($schema->database_exists('absent'));$db->native->rows=[];self::assertFalse($schema->database_exists('absent'));
        $db->native->fail=true;self::assertFalse($schema->database_exists('failure'));
        $db->native->onFailure=fn()=>$db->disconnect();try{$schema->database_exists('failure');self::fail('Disconnected schema failure swallowed');}catch(\Database_Exception $error){self::assertNotSame('',$error->getMessage());}
    }
    public function testDblibMetadataDecodesNativeTypeRowsAndUnsupportedCapabilities(): void
    {
        $db=$this->connection('dblib');$db->native->rows=[['name'=>'items']];self::assertSame(['items'],$db->list_tables());self::assertSame(['items'],$db->list_tables('item%'));
        $base=['Default'=>null,'Null'=>'YES','Collation'=>'fixture','Comment'=>'note','Extra'=>'','Key'=>'','Privileges'=>'select'];
        $db->native->rows=[];
        foreach (['decimal(8,2)','int(10)','varbinary(16)','varchar(40)','text',"enum('one','two')", "set('one','two')"] as $index=>$type) $db->native->rows[]=['Field'=>'c'.$index,'Type'=>$type]+$base;
        $columns=$db->list_columns('items','c%');self::assertSame('8',$columns['c0']['numeric_precision']);self::assertSame('2',$columns['c0']['numeric_scale']);self::assertSame('10',$columns['c1']['display']);self::assertSame('16',$columns['c2']['character_maximum_length']);self::assertSame('fixture',$columns['c4']['collation_name']);self::assertSame(['one','two'],$columns['c5']['options']);self::assertSame(7,$columns['c6']['ordinal_position']);
        $db->set_charset('ignored');self::assertSame([],$db->native->attributes);
        try{(new \Database_Dblib_Schema('fixture',$db))->database_exists('fixture');self::fail('Unsupported capability accepted');}catch(\FuelException $e){self::assertStringContainsString('not implemented',$e->getMessage());}
        $GLOBALS['database_tsql_windows']=true;
        try{$this->connection('dblib');self::fail('Windows driver accepted');}catch(\Database_Exception $e){self::assertStringContainsString('does not work well on Windows',$e->getMessage());}finally{unset($GLOBALS['database_tsql_windows']);}
    }
}

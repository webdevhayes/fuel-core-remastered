<?php
namespace Fuel\Core;
function is_windows() { return $GLOBALS['database_tsql_windows'] ?? \is_windows(); }
namespace Fuel\Core\Tests\Remaster;
/** Only the native transport is substituted; statements/results are genuine PDO SQLite. */
final class DatabaseTsqlNativeBoundary
{
    public array $statements=[];
    public array $attributes=[];
    public array $rows=[];
    public bool $fail=false;
    public mixed $onFailure=null;
    private \PDO $pdo;
    public function __construct(){ $this->pdo=new \PDO('sqlite::memory:'); }
    public function query($sql){
        $this->statements[]=$sql;
        if ($this->fail) {if ($this->onFailure) ($this->onFailure)(); return $this->pdo->query('SELECT * FROM missing_tsql_boundary_table');}
        $parts=[];
        foreach($this->rows as $row){$columns=[];foreach($row as $name=>$value){$columns[]=($value===null?'NULL':$this->pdo->quote((string)$value)).' AS "'.$name.'"';}$parts[]='SELECT '.implode(', ',$columns);}
        return $this->pdo->query($parts ? implode(' UNION ALL ',$parts) : 'SELECT 1 WHERE 0');
    }
    public function setAttribute($attribute,$value){$this->attributes[$attribute]=$value;return true;}
    public function __call($method,$arguments){return $this->pdo->$method(...$arguments);}
}
trait DatabaseTsqlBoundaryTrait
{
    public DatabaseTsqlNativeBoundary $native;
    public function __construct($name,array $config){parent::__construct($name,$config);$this->native=new DatabaseTsqlNativeBoundary;$this->_connection=$this->native;}
}
final class DatabaseSqlsrvBoundaryConnection extends \Fuel\Core\Database_Sqlsrv_Connection {use DatabaseTsqlBoundaryTrait;}
final class DatabaseDblibBoundaryConnection extends \Fuel\Core\Database_Dblib_Connection {use DatabaseTsqlBoundaryTrait;}

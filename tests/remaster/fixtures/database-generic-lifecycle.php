<?php
namespace Fuel\Core\Tests\Remaster;
/** A minimal native PDO transport exercises the abstract connection extension contract. */
final class DatabaseGenericLifecycleConnection extends \Fuel\Core\Database_Connection
{
    private \PDO $native;
    public bool $rejectBegin=false;
    public function __construct(bool $withSchema=true){if ($withSchema) $this->_schema=new \Database_SQLite_Schema('generic_lifecycle',$this);parent::__construct('generic_lifecycle',['identifier'=>'"']);$this->connect();}
    public function connect(){$this->native=new \PDO('sqlite::memory:');$this->_connection=$this->native;return true;}
    public function disconnect(){$this->_connection=null;return true;}
    public function set_charset($charset){}
    public function cache($result,$sql,$as_object=null){return new \Database_PDO_Cached($result,$sql,$as_object);}
    public function query($type,$sql,$as_object=false,$caching=true){$statement=$this->native->query($sql);return $type===\DB::SELECT?new \Database_PDO_Cached($statement,$sql,$as_object):$statement->rowCount();}
    public function list_tables($like=null){return [];}
    public function list_columns($table,$like=null){return [];}
    public function list_indexes($table,$like=null){return [];}
    public function escape($value){return $this->native->quote($value);}
    protected function driver_start_transaction(){return $this->rejectBegin?false:$this->native->beginTransaction();}
    protected function driver_commit(){return $this->native->commit();}
    protected function driver_rollback(){return $this->native->rollBack();}
}

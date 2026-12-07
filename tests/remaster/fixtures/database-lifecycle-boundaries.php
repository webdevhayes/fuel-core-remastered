<?php
namespace Fuel\Core\Tests\Remaster;
/** Real PDO statements with controlled adapter fault/capability boundaries. */
final class DatabaseLifecyclePdoAdapter
{
    public function __construct(private \PDO $native,private \Fuel\Core\Database_Connection $owner,private array $config){}
    public function query($sql) {
        if(!empty($this->config['lifecycle_maintenance_response'])){
            $row=$this->config['lifecycle_maintenance_response'];return $this->native->query('SELECT '.$this->native->quote($row['type']).' AS Msg_type, '.$this->native->quote($row['message']).' AS Msg_text, \'fixture table\' AS "Table"');
        }
        try{$result=$this->native->query(!empty($this->config['lifecycle_force_query_failure'])?'SELECT * FROM coverage_missing_native_fault':$sql);}
        catch(\PDOException $error){if(!empty($this->config['lifecycle_drop_on_failure']))$this->owner->disconnect();throw $error;}
        if($result===false && !empty($this->config['lifecycle_drop_on_failure']))$this->owner->disconnect();
        return $result;
    }
    public function __call($method,$args){return $this->native->$method(...$args);}
}
final class DatabaseLifecyclePdoBoundaryConnection extends \Fuel\Core\Database_PDO_Connection
{
    public function __construct($name,array $config){parent::__construct($name,$config);}
    protected function _connect(){parent::_connect();$native=$this->_connection;$this->_connection=new DatabaseLifecyclePdoAdapter($native,$this,$this->_config);if(!empty($this->_config['lifecycle_post_connect_failure']))$native->query('SELECT * FROM coverage_missing_native_setup');}
}
final class DatabaseLifecycleCloseFailureMysqli extends \mysqli
{
    public bool $failClose=true;
    public function close(): true {if($this->failClose)throw new \RuntimeException('fixture close failed');return parent::close();}
}
final class DatabaseLifecycleRejectingEscape
{
    public string $error='fixture driver refused escaping';
    public int $errno=500;
    public function real_escape_string($value){return false;}
}
if(!class_exists('Database_Lifecyclepdo_Connection',false))class_alias(DatabaseLifecyclePdoBoundaryConnection::class,'Database_Lifecyclepdo_Connection');

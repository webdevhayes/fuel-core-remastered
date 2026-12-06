<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SqliteTransactionIntegrationMatrixTest extends TestCase
{
    public static function scenarios(): array
    {
        $cases = [];
        foreach ([0,1,2,3,4,5,6,7,8,9] as $id) {
            foreach (['commit','rollback','nested_commit','nested_rollback','rollback_all'] as $mode) {
                $cases[] = [$id,$mode];
            }
        }
        return $cases;
    }

    #[DataProvider('scenarios')]
    public function testTransactionPersistence(int $id,string $mode): void
    {
        self::assertContains('sqlite',PDO::getAvailableDrivers());
        $name = 'sqlite_round4_matrix';
        $db = \Database_Connection::instance($name,[
            'type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:'],
            'charset'=>'','read_after_write'=>'sticky',
        ]);
        try {
            $db->query(\DB::UPDATE,'CREATE TABLE records (id INTEGER PRIMARY KEY, label TEXT)',false);
            $db->reset_read_consistency();
            $db->start_transaction();
            self::assertTrue($db->in_transaction());
            $db->query(\DB::INSERT,'INSERT INTO records VALUES ('.$id.', '.$db->quote('Café').')',false);
            if (str_starts_with($mode,'nested') || $mode === 'rollback_all') {
                $db->start_transaction();
                $db->query(\DB::INSERT,'INSERT INTO records VALUES ('.($id+100).', '.$db->quote('nested').')',false);
                if ($mode === 'nested_commit') {
                    $db->commit_transaction();
                } elseif ($mode === 'nested_rollback') {
                    $db->rollback_transaction(false);
                }
            }
            if ($mode === 'rollback' || $mode === 'rollback_all') {
                $db->rollback_transaction();
            } else {
                $db->commit_transaction();
            }
            self::assertFalse($db->in_transaction());
            $expected = match($mode) { 'rollback','rollback_all'=>0,'nested_commit'=>2,default=>1 };
            self::assertSame($expected,(int)$db->query(\DB::SELECT,'SELECT COUNT(*) AS total FROM records',false)->get('total'));
            self::assertContains('records',$db->list_tables());
            self::assertSame('PRI',$db->list_columns('records')['id']['key']);
        } finally {
            $db->disconnect();
            unset(\Database_Connection::$instances[$name]);
        }
    }
}

<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

class CrudCoverageRecord extends \Model_Crud
{
    protected static $_table_name = 'crud_coverage_records';
    protected static $_properties = ['id', 'name', 'category'];
    protected static $_defaults = ['category' => 'default'];
    protected static $_connection;
    public static function useConnection(string $name): void { static::$_connection = $name; }
}

class CrudCoverageValidated extends CrudCoverageRecord
{
    protected static $_rules = ['name' => 'trim|required'];
    protected static $_labels = ['name' => 'Record name'];
}

class CrudCoverageTimestamped extends CrudCoverageRecord
{
    protected static $_created_at = 'created_at';
    protected static $_updated_at = 'updated_at';
}

class CrudCoverageMysqlTimestamped extends CrudCoverageTimestamped
{
    protected static $_mysql_timestamp = true;
}

class CrudCoverageWhitelist extends CrudCoverageRecord { protected static $_mass_whitelist = ['name']; }
class CrudCoverageBlacklist extends CrudCoverageRecord { protected static $_mass_blacklist = ['secret']; }

final class CrudModelLifecycleCoverageTest extends TestCase
{
    private array $config;
    private string $name;
    private \Database_Connection $db;

    protected function setUp(): void
    {
        \Config::load('db', true);
        $this->config = \Config::get('db');
        $this->name = 'crud-coverage-'.bin2hex(random_bytes(5));
        $this->db = \Database_Connection::instance($this->name, ['type' => 'pdo', 'connection' => ['dsn' => 'sqlite::memory:'], 'identifier' => '"', 'charset' => null]);
        \Config::set('db.active', $this->name);
        CrudCoverageRecord::useConnection($this->name);
        $this->db->query(\DB::UPDATE, 'CREATE TABLE crud_coverage_records (id INTEGER PRIMARY KEY, name TEXT, category TEXT, created_at TEXT, updated_at TEXT)', false);
    }

    protected function tearDown(): void
    {
        $this->db->disconnect();
        unset(\Database_Connection::$instances[$this->name]);
        \Config::set('db', $this->config);
    }

    public function testCreateReadUpdateDeleteAndFreeze(): void
    {
        $record = CrudCoverageRecord::forge(['name' => 'first']);
        self::assertTrue($record->is_new());
        self::assertSame(1, $record->save()[1]);
        self::assertFalse($record->is_new());
        self::assertSame('default', $record->category);
        self::assertSame('first', CrudCoverageRecord::find_by_pk($record->id)->name);
        $record->name = 'updated';
        self::assertSame(1, $record->save());
        self::assertSame('updated', CrudCoverageRecord::find_one_by('name', 'updated')->name);
        self::assertSame(1, CrudCoverageRecord::count());
        self::assertSame(1, $record->delete());
        self::assertTrue($record->frozen());
        self::assertNull(CrudCoverageRecord::find_by_pk($record->id));
        $this->expectException(\Exception::class);
        $record->save();
    }

    public function testQueriesSupportClosuresLimitsOrderingGroupingAndMagicFinders(): void
    {
        foreach (['alpha', 'beta', 'gamma'] as $name) { CrudCoverageRecord::forge(['name' => $name])->save(); }
        self::assertCount(2, CrudCoverageRecord::find_all(2, 1));
        self::assertCount(3, CrudCoverageRecord::find_by());
        self::assertCount(1, CrudCoverageRecord::find_by([['name', '=', 'alpha']]));
        self::assertSame('beta', CrudCoverageRecord::find_one_by_name('beta')->name);
        self::assertCount(1, CrudCoverageRecord::find_by_name('gamma'));
        self::assertCount(1, CrudCoverageRecord::find(static fn ($query) => $query->where('name', 'beta')));
        self::assertSame('gamma', CrudCoverageRecord::find(['select' => 'name', 'order_by' => ['name' => 'desc'], 'limit' => 1])[0]->name);
        self::assertSame(['default' => 3], CrudCoverageRecord::count('id', true, [], 'category'));
        self::assertSame(1, CrudCoverageRecord::count('id', false, [['name', '=', 'alpha']]));
        self::assertNull(CrudCoverageRecord::find_one_by('name', 'missing'));
    }

    public function testArrayAccessIterationAndSanitization(): void
    {
        $record = CrudCoverageRecord::forge(['name' => '<name>', 'category' => 'group']);
        self::assertTrue(isset($record->name));
        self::assertTrue(isset($record['name']));
        $record['name'] = '<updated>';
        self::assertSame('<updated>', $record['name']);
        self::assertSame($record->to_array(), iterator_to_array($record));
        self::assertTrue($record->sanitize()->sanitized());
        self::assertSame('&lt;updated&gt;', $record->name);
        self::assertFalse($record->unsanitize()->sanitized());
        unset($record['category']);
        self::assertFalse(isset($record->category));
        $record->extra = 'value';
        unset($record->extra);
        self::assertFalse(isset($record['extra']));
        self::assertTrue($record->validates());
        $this->expectException(\OutOfBoundsException::class);
        $record->missing;
    }

    public function testNativeSerializationRoundTripPreservesFlagsAndData(): void
    {
        $record = CrudCoverageRecord::forge(['id' => 42, 'name' => 'persisted']);
        $record->frozen(true);
        $copy = unserialize(serialize($record));
        self::assertSame($record->to_array(), $copy->to_array());
        self::assertFalse($copy->is_new());
        self::assertTrue($copy->frozen());
    }

    public function testLegacySerializationRoundTripPreservesFlagsAndData(): void
    {
        $record = CrudCoverageRecord::forge(['id' => 42, 'name' => 'persisted']);
        $record->frozen(true);
        $copy = CrudCoverageRecord::forge();
        $copy->unserialize($record->serialize());
        self::assertSame($record->to_array(), $copy->to_array());
        self::assertFalse($copy->is_new());
        self::assertTrue($copy->frozen());
        $copy->unserialize(serialize(['name' => 'legacy']));
        self::assertTrue($copy->is_new());
        self::assertFalse($copy->frozen());
    }

    public function testValidationRejectsMissingNamesAndPersistsNormalizedValues(): void
    {
        $record = CrudCoverageValidated::forge(['name' => '']);
        self::assertFalse($record->validates());
        self::assertFalse($record->save());
        self::assertSame(0, CrudCoverageRecord::count());
        $record->name = '  normalized  ';
        self::assertTrue($record->validates());
        self::assertSame(1, $record->save()[1]);
        self::assertSame('normalized', $record->name);
        self::assertSame($record->validation(), $record->validation());
    }

    public function testTimestampModesAndMassAssignmentRestrictions(): void
    {
        $record = CrudCoverageTimestamped::forge(['name' => 'numeric time']);
        self::assertSame(1, $record->save()[1]);
        self::assertIsInt($record->created_at);
        self::assertIsInt($record->updated_at);
        $record = CrudCoverageMysqlTimestamped::forge(['name' => 'mysql time']);
        self::assertSame(1, $record->save()[1]);
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} /', $record->created_at);
        self::assertSame($record->created_at, $record->updated_at);
        self::assertSame(['name' => 'allowed'], CrudCoverageWhitelist::forge(['name' => 'allowed', 'secret' => 'blocked'])->to_array());
        self::assertSame(['name' => 'allowed'], CrudCoverageBlacklist::forge(['name' => 'allowed', 'secret' => 'blocked'])->to_array());
        $record->sanitize();
        $record->rewind();
        self::assertNotNull($record->current());
        self::assertNotNull($record->next());
        self::assertSame('mysql time', $record['name']);
    }

    public function testUnknownDynamicFindersFailClearly(): void
    {
        $this->expectException(\BadMethodCallException::class);
        CrudCoverageRecord::missing_method();
    }

    public function testInvalidCountConditionsAreRejected(): void
    {
        $this->expectException(\FuelException::class);
        CrudCoverageRecord::count('id', true, 'invalid');
    }

    public function testMissingArrayOffsetsFailClearly(): void
    {
        $record = CrudCoverageRecord::forge();
        $this->expectException(\OutOfBoundsException::class);
        $record['missing'];
    }
}

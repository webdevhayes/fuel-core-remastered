<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LegacyCacheLifecycleCoverageTest extends TestCase
{
    public static function drivers(): iterable
    {
        yield ['apc'];
        yield ['xcache'];
    }

    private function cache(string $driver, string $identifier, array $overrides = []): \Cache_Storage_Driver
    {
        require_once __DIR__.'/fixtures/legacy-cache-boundary.php';
        class_exists('Cache');
        $config = ['driver' => $driver, 'expiration' => null, $driver => $overrides + ['cache_id' => 'legacy_coverage']];
        \Config::set('cache', $config + \Config::get('cache'));
        $class = '\\Cache_Storage_'.ucfirst($driver);
        return new $class($identifier, $config);
    }

    private function assertMissing(\Cache_Storage_Driver $cache): void
    {
        try { $cache->get(); self::fail('The cache entry must be absent.'); }
        catch (\CacheNotFoundException $exception) { self::assertInstanceOf(\CacheNotFoundException::class, $exception); }
    }

    #[DataProvider('drivers')]
    public function testValuesRoundTripAndIndividualDeletionIsIdempotent(string $driver): void
    {
        $this->cache($driver, 'section.item')->set(['value' => '<data>']);
        self::assertSame(['value' => '<data>'], $this->cache($driver, 'section.item')->get());
        $this->cache($driver, 'section.item')->set('updated');
        self::assertSame('updated', $this->cache($driver, 'section.item')->get());
        self::assertTrue($this->cache($driver, 'section.item')->check_dependencies([]));
        $this->cache($driver, 'section.item')->delete();
        $this->cache($driver, 'section.item')->delete();
        $this->assertMissing($this->cache($driver, 'section.item'));
    }

    #[DataProvider('drivers')]
    public function testSectionPurgeIncludesDescendantsAndPreservesOtherSections(string $driver): void
    {
        foreach (['section.item', 'section.nested.item', 'sectional.item', 'other.item'] as $id) { $this->cache($driver, $id)->set($id); }
        $this->cache($driver, 'unused')->delete_all('section');
        $this->assertMissing($this->cache($driver, 'section.item'));
        $this->assertMissing($this->cache($driver, 'section.nested.item'));
        self::assertSame('sectional.item', $this->cache($driver, 'sectional.item')->get());
        self::assertSame('other.item', $this->cache($driver, 'other.item')->get());
        $this->cache($driver, 'unused')->delete_all(null);
        $this->assertMissing($this->cache($driver, 'other.item'));
    }

    #[DataProvider('drivers')]
    public function testZeroSectionIsNotAWholeNamespacePurge(string $driver): void
    {
        $this->cache($driver, '0.item')->set('zero');
        $this->cache($driver, 'other.item')->set('other');
        $this->cache($driver, 'unused')->delete_all('0');
        $this->assertMissing($this->cache($driver, '0.item'));
        self::assertSame('other', $this->cache($driver, 'other.item')->get());
    }

    #[DataProvider('drivers')]
    public function testWriteFailureIsReported(string $driver): void
    {
        $cache = $this->cache($driver, 'failed');
        \LegacyCacheCoverageBoundary::$rejectWrites = true;
        $this->expectException(\RuntimeException::class);
        $cache->set('not stored');
    }

    public static function invalidPayloads(): iterable
    {
        foreach (['apc', 'xcache'] as $driver) {
            foreach ([false, 'missing metadata', '{{Fuel_Cache_Properties}}invalid{{/Fuel_Cache_Properties}}data'] as $payload) { yield [$driver, $payload]; }
        }
    }

    #[DataProvider('invalidPayloads')]
    public function testCorruptedExternalPayloadIsAMiss(string $driver, mixed $payload): void
    {
        $this->cache($driver, 'section.item')->set('original');
        $key = \LegacyCacheCoverageBoundary::$stores[$driver]['legacy_coverage.section']['item'][0];
        \LegacyCacheCoverageBoundary::$stores[$driver][$key] = $payload;
        $this->assertMissing($this->cache($driver, 'section.item'));
    }

    #[DataProvider('drivers')]
    public function testInvalidNamespaceFallsBackToTheDefault(string $driver): void
    {
        $this->cache($driver, 'fallback', ['cache_id' => []])->set('value');
        self::assertArrayHasKey('fuel', \LegacyCacheCoverageBoundary::$stores[$driver]);
        self::assertSame('value', $this->cache($driver, 'fallback', ['cache_id' => ''])->get());
    }

    #[DataProvider('drivers')]
    public function testMissingOptionalRuntimeProducesAnActionableError(string $driver): void
    {
        $class = '\\Cache_Storage_'.ucfirst($driver);
        $this->expectException(\FuelException::class);
        new $class('missing', ['driver' => $driver]);
    }
}

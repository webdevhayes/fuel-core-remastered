<?php
namespace {
    final class LegacyCacheCoverageBoundary
    {
        public static array $stores = ['apc' => [], 'xcache' => []];
        public static bool $rejectWrites = false;
        public static function put(string $driver, string $key, mixed $value): bool
        {
            if (self::$rejectWrites) { return false; }
            self::$stores[$driver][$key] = $value;
            return true;
        }
    }
    function apc_store($key, $value, $ttl = 0) { return LegacyCacheCoverageBoundary::put('apc', $key, $value); }
    function apc_fetch($key) { return LegacyCacheCoverageBoundary::$stores['apc'][$key] ?? false; }
    function apc_delete($key) { unset(LegacyCacheCoverageBoundary::$stores['apc'][$key]); return true; }
    function xcache_set($key, $value, $ttl = 0) { return LegacyCacheCoverageBoundary::put('xcache', $key, $value); }
    function xcache_get($key) { return LegacyCacheCoverageBoundary::$stores['xcache'][$key] ?? null; }
    function xcache_unset($key) { unset(LegacyCacheCoverageBoundary::$stores['xcache'][$key]); return true; }
}

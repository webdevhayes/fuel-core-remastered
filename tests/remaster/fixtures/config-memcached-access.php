<?php
namespace Fuel\Core\Tests\Remaster;

class ConfigMemcachedCoverageAccess extends \Config_Memcached
{
    protected static $config = ['identifier' => 'coverage-config', 'servers' => []];
    protected static $memcached = false;
    public static function configure(array $servers): void { static::$config['servers'] = $servers; static::$memcached = false; }
    public static function client(): \Memcached { return static::$memcached; }
    public static function replaceClient($client) { $old = static::$memcached; static::$memcached = $client; return $old; }
    public function parse(string $value): string { return $this->parse_vars($value); }
    public function prepare(array $value): array { $this->prep_vars($value); return $value; }
}

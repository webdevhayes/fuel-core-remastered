<?php
namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SessionFacadeBoundaryCoverageTest extends TestCase
{
    public static function missingDrivers(): iterable { yield ['forge']; yield ['active']; }
    #[DataProvider('missingDrivers')]
    public function testMissingDriversFailBeforeCreatingAnInstance(string $method): void
    {
        $old = \Config::get('session');
        try {
            \Config::set('session', ['driver' => '']);
            $this->expectException(\Session_Exception::class);
            $method === 'forge' ? \Session::forge(['driver' => '']) : \Session::active();
        } finally { \Config::set('session', $old); }
    }
}

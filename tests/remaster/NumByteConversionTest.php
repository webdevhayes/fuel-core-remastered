<?php
use PHPUnit\Framework\TestCase;
final class NumByteConversionTest extends TestCase {
 public function testByteConversion(): void {
  self::assertEquals(1000,\Fuel\Core\Num::bytes('1000'));
  self::assertEquals(204800,\Fuel\Core\Num::bytes('200K'));
  self::assertEquals(5242880,\Fuel\Core\Num::bytes('5MiB'));
  self::assertEquals(2684354560,\Fuel\Core\Num::bytes('2.5GB'));
 }
 public function testInvalidByteUnit(): void {
  $this->expectException(\Exception::class);
  \Fuel\Core\Num::bytes('invalid');
 }
}

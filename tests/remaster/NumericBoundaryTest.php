<?php
use PHPUnit\Framework\TestCase;
final class NumericBoundaryTest extends TestCase {
 public function testQuantityBoundaries(): void {
  self::assertSame(999, \Fuel\Core\Num::quantity(999));
  self::assertSame('1K', \Fuel\Core\Num::quantity(1000));
  self::assertSame('1.5K', \Fuel\Core\Num::quantity(1500,1));
  self::assertSame('1M', \Fuel\Core\Num::quantity(1000000));
  self::assertSame('1B', \Fuel\Core\Num::quantity(1000000000));
 }
 public function testByteFormatting(): void {
  self::assertFalse(\Fuel\Core\Num::format_bytes(0));
  self::assertFalse(\Fuel\Core\Num::format_bytes(-1));
  self::assertSame('1 KB', \Fuel\Core\Num::format_bytes(1024));
  self::assertSame('1.50 MB', \Fuel\Core\Num::format_bytes(1572864,2));
  self::assertSame('1 GB', \Fuel\Core\Num::format_bytes(1073741824));
  self::assertSame('1 TB', \Fuel\Core\Num::format_bytes(1099511627776));
 }
}

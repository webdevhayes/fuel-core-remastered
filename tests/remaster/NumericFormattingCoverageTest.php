<?php
use PHPUnit\Framework\TestCase;
final class NumericFormattingCoverageTest extends TestCase {
 public function testFormattingAndMasking(): void {
  self::assertSame('(123) 456-7890', \Fuel\Core\Num::format('1234567890','(000) 000-0000'));
  self::assertSame('123', \Fuel\Core\Num::format('123',''));
  self::assertSame('', \Fuel\Core\Num::format('','000'));
  self::assertSame('**** **** **** 5678', \Fuel\Core\Num::mask_string('1234567812345678','**** **** **** 0000'));
  self::assertSame('123', \Fuel\Core\Num::mask_string('123',''));
  self::assertSame('', \Fuel\Core\Num::mask_string('','***'));
  self::assertSame('12/34', \Fuel\Core\Num::format_exp('1234','00/00'));
  self::assertSame('***4', \Fuel\Core\Num::mask_credit_card('1234','***0'));
  self::assertSame('123-4567', \Fuel\Core\Num::format_phone('1234567','000-0000'));
 }
 public function testExplicitLocaleSeparators(): void {
  self::assertSame(1234.56,\Fuel\Core\Num::floatval('1.234,56','.',','));
  self::assertSame(-1234.56,\Fuel\Core\Num::floatval(' -1,234.56 ',',','.'));
  self::assertSame(1234.5,\Fuel\Core\Num::floatval('1 234,5',' ',','));
 }
}

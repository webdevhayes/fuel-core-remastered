<?php
use PHPUnit\Framework\TestCase;
use Fuel\Core\Str;
final class StringLastCharacterRegressionTest extends TestCase {
 public function testLastCharacterSearch(): void {
  self::assertSame('éz',Str::strrchr('aébéz','é',false,'UTF-8'));
  self::assertSame('aéb',Str::strrchr('aébéz','é',true,'UTF-8'));
  self::assertFalse(Str::strrchr('abc','z',false,'UTF-8'));
 }
}

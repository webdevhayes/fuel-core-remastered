<?php
use PHPUnit\Framework\TestCase;
use Fuel\Core\Str;
final class StringSearchCoverageTest extends TestCase {
 public function testInsensitivePositions(): void {self::assertSame(0,Str::stripos('É猫é','é',0,'UTF-8'));self::assertSame(2,Str::strripos('É猫é','É',0,'UTF-8'));self::assertFalse(Str::stripos('abc','z'));}
 public function testSubstringSearch(): void {self::assertSame('猫é',Str::strstr('é猫é','猫',false,'UTF-8'));self::assertSame('é',Str::strstr('é猫é','猫',true,'UTF-8'));self::assertSame('Éabc',Str::stristr('xÉabc','é',false,'UTF-8'));self::assertFalse(Str::stristr('abc','z'));}
}

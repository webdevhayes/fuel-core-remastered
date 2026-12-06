<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Str;
final class StringSerializedMatrixTest extends TestCase {
 public static function serializedCases(): array {return [['b:0;',true],['b:1;',true],['N;',true],['i:0;',true],['i:-42;',true],['s:0:"";',true],['a:0:{}',true],['d:1.5;',true],['',false],['not serialized',false],['a:2:{}',false]];}
 #[DataProvider('serializedCases')]
 public function testSerialized(string $value,bool $expected): void {self::assertSame($expected,Str::is_serialized($value));}
}

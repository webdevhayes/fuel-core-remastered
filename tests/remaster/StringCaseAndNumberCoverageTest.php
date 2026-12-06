<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Str;
final class StringCaseAndNumberCoverageTest extends TestCase {
 public static function cases(): array {return [['lcfirst','ÉCOLE','éCOLE'],['lcfirst','Hello','hello'],['lcfirst','',''],['ucfirst','école','École'],['ucfirst','hELLO','HELLO'],['ucfirst','',''],['ucwords','hELLO wORLD','Hello World'],['ucwords','éCOLE française','École Française'],['lower','ÉCOLE','école'],['upper','école','ÉCOLE']];}
 #[DataProvider('cases')]
 public function testCase(string $method,string $input,string $expected): void {self::assertSame($expected,Str::$method($input,'UTF-8'));}
 public static function numbers(): array {return [[1234.567,2,',','.','1,234.57'],[-1234.567,2,',','.','-1,234.57'],[1234.5,1,'.',',','1.234,5'],[0,2,',','.','0.00'],[1234,0,' ','.','1 234']];}
 #[DataProvider('numbers')]
 public function testNumber(float $value,int $digits,string $thousands,string $decimal,string $expected): void {self::assertSame($expected,Str::number_format($value,$digits,$thousands,$decimal));}
 public function testAliases(): void {self::assertSame(3,Str::length('é猫a','UTF-8'));self::assertSame('猫',Str::sub('é猫a',1,1,'UTF-8'));}
}

<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Date;
final class DateValidationMatrixTest extends TestCase {
 public static function cases(): array {$r=[];foreach([1900,2000,2023,2024,2100] as $year){foreach([[1,31,true],[2,28,true],[2,29,$year%400===0||($year%4===0&&$year%100!==0)],[2,30,false],[4,31,false],[6,30,true],[12,31,true],[13,1,false],[0,1,false],[1,0,false]] as [$m,$d,$valid])$r[]=[sprintf('%04d-%02d-%02d',$year,$m,$d),$valid];}return $r;}
 #[DataProvider('cases')]
 public function testCalendarValidation(string $input,bool $valid): void {self::assertSame($valid,Date::is_valid($input,'Y-m-d'));}
}

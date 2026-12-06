<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class SubstringCountOffsetTest extends TestCase {
 public static function cases(): array {
 $cases=[];
 foreach(['a','é','界','🙂','ab'] as $needle){
 $haystack=$needle.'-'.$needle.'-'.$needle;
 $length=mb_strlen($haystack,'UTF-8');
 foreach([0,1,2,3,4,-1,-2,-3,-4,-$length] as $offset){
 $expected=substr_count(mb_substr($haystack,$offset,null,'UTF-8'),$needle);
 $cases[]=[$haystack,$needle,$offset,$expected];
 }}
 return $cases;
 }
 #[DataProvider('cases')]
 public function testCount(string $haystack,string $needle,int $offset,int $expected): void {
 self::assertSame($expected,\Fuel\Core\Str::substr_count($haystack,$needle,$offset,'UTF-8'));
 }
}

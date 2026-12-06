<?php
use PHPUnit\Framework\TestCase;
use Fuel\Core\Arr;
final class ArrayMergeBoundaryTest extends TestCase {
 public function testNonConflictingNumericKeys(): void {self::assertSame([2=>'a',5=>'b'],Arr::merge([2=>'a'],[5=>'b']));}
 public function testScalarReplacement(): void {self::assertSame(['a'=>2],Arr::merge(['a'=>['x'=>1]],['a'=>2]));self::assertSame(['a'=>['x'=>1]],Arr::merge_assoc(['a'=>2],['a'=>['x'=>1]]));}
 public function testMultipleSources(): void {self::assertSame(['a'=>3,'b'=>2],Arr::merge(['a'=>1],['b'=>2],['a'=>3]));}
}

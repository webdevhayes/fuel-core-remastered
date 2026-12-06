<?php
use PHPUnit\Framework\TestCase;
use Fuel\Core\Arr;
final class ArraySubsetCoverageTest extends TestCase {
 public function testSubset(): void {
  self::assertSame(['a'=>['b'=>1],'missing'=>9],Arr::subset(['a'=>['b'=>1,'c'=>2]],['a.b','missing'],9));
 }
 public function testValueNeighbours(): void {
  $a=['a'=>1,'b'=>2,'c'=>3];
  self::assertSame(1,Arr::previous_by_value($a,2));
  self::assertSame('a',Arr::previous_by_value($a,2,false));
  self::assertNull(Arr::previous_by_value($a,1));
  self::assertFalse(Arr::previous_by_value($a,'2',true,true));
  self::assertSame(3,Arr::next_by_value($a,2));
  self::assertSame('c',Arr::next_by_value($a,2,false));
  self::assertNull(Arr::next_by_value($a,3));
  self::assertFalse(Arr::next_by_value($a,4));
 }
}

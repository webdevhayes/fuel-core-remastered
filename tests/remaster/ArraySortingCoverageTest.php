<?php
use PHPUnit\Framework\TestCase;
use Fuel\Core\Arr;
final class ArraySortingCoverageTest extends TestCase {
 public function testSorting(): void {
  $a=[['v'=>3],['v'=>1],['v'=>2]];
  self::assertSame([['v'=>1],['v'=>2],['v'=>3]],Arr::sort($a,'v'));
  self::assertSame([['v'=>3],['v'=>2],['v'=>1]],Arr::sort($a,'v','desc'));
  self::assertSame([],Arr::sort([],'v'));
  self::assertSame([['v'=>1],['v'=>2],['v'=>3]],Arr::multisort($a,['v'=>SORT_ASC]));
 }
 public function testInvalidSortOrder(): void {
  $this->expectException(InvalidArgumentException::class);
  Arr::sort([['v'=>1]],'v','invalid');
 }
 public function testMerges(): void {
  self::assertSame(['a'=>['x'=>1,'y'=>2],0=>'a',1=>'b'],Arr::merge(['a'=>['x'=>1],0=>'a'],['a'=>['y'=>2],0=>'b']));
  self::assertSame(['a'=>['x'=>1,'y'=>2],0=>'b'],Arr::merge_assoc(['a'=>['x'=>1],0=>'a'],['a'=>['y'=>2],0=>'b']));
  self::assertSame(['new'=>1,'b'=>2],Arr::replace_key(['old'=>1,'b'=>2],'old','new'));
  self::assertEquals(2,Arr::average([1,2,3]));
  self::assertSame(0,Arr::average([]));
 }
 public function testInsertionByValue(): void {
  $a=[1,3]; self::assertTrue(Arr::insert_before_value($a,2,3));
  self::assertTrue(Arr::insert_after_value($a,4,3));
  self::assertSame([1,2,3,4],$a);
  Arr::prepend($a,'first',0);
  self::assertSame('first',array_key_first($a));
 }
}

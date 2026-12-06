<?php
use PHPUnit\Framework\TestCase;
use Fuel\Core\Arr;
final class ArraySearchCoverageTest extends TestCase {
 public function testRecursiveSearch(): void {
  $a=['first'=>1,'nested'=>['value'=>'2']];
  self::assertTrue(Arr::in_array_recursive(2,$a));
  self::assertFalse(Arr::in_array_recursive(2,$a,true));
  self::assertTrue(Arr::in_array_recursive('2',$a,true));
  self::assertSame('nested.value',Arr::search($a,'2'));
  self::assertSame('nested/value',Arr::search($a,'2',null,true,'/'));
  self::assertSame('missing',Arr::search($a,'2','missing',false));
  self::assertTrue(Arr::is_multi($a));
  self::assertFalse(Arr::is_multi($a,true));
 }
 public function testCollectionUtilities(): void {
  self::assertSame([0=>1,1=>'1',3=>2],Arr::unique([1,'1',1,2]));
  self::assertSame(5,Arr::sum([['v'=>2],['v'=>3]],'v'));
  self::assertSame([0=>'a','nested'=>[0=>'b']],Arr::reindex([4=>'a','nested'=>[7=>'b']]));
 }
 public function testNeighbours(): void {
  $a=['a'=>1,'b'=>2,'c'=>3];
  self::assertSame('a',Arr::previous_by_key($a,'b'));
  self::assertSame(1,Arr::previous_by_key($a,'b',true));
  self::assertNull(Arr::previous_by_key($a,'a'));
  self::assertFalse(Arr::previous_by_key($a,'missing'));
  self::assertSame('c',Arr::next_by_key($a,'b'));
  self::assertSame(3,Arr::next_by_key($a,'b',true));
  self::assertNull(Arr::next_by_key($a,'c'));
  self::assertFalse(Arr::next_by_key($a,'missing'));
 }
}

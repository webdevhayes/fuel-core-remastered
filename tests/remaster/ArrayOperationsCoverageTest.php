<?php
use PHPUnit\Framework\TestCase;
use Fuel\Core\Arr;
final class ArrayOperationsCoverageTest extends TestCase {
 public function testNestedOperations(): void {
  $a=['a'=>['b'=>null],'a.b'=>7];
  self::assertSame(7,Arr::get($a,'a.b'));
  self::assertSame($a,Arr::get($a,null));
  self::assertSame(['a.b'=>7,'missing'=>9],Arr::get($a,['a.b','missing'],9));
  self::assertSame(8,Arr::get($a,'missing',fn()=>8));
  Arr::set($a,['a.c'=>3,'d.e'=>4]);
  self::assertTrue(Arr::key_exists($a,'a.c'));
  self::assertFalse(Arr::key_exists($a,'a.z'));
  self::assertSame(['a.c'=>true,'missing'=>false],Arr::delete($a,['a.c','missing']));
  self::assertFalse(Arr::delete($a,null));
  Arr::set($a,null,['reset'=>true]);
  self::assertSame(['reset'=>true],$a);
 }
 public function testCollectionConversions(): void {
  $rows=[['id'=>1,'name'=>'a'],['id'=>2,'name'=>'b']];
  self::assertSame(['a','b'],Arr::pluck($rows,'name'));
  self::assertSame([1=>'a',2=>'b'],Arr::pluck($rows,'name','id'));
  self::assertSame([1=>'a',2=>'b'],Arr::assoc_to_keyval($rows,'id','name'));
  self::assertSame($rows,Arr::keyval_to_assoc([1=>'a',2=>'b'],'id','name'));
  self::assertSame(['a'=>1,'b'=>2],Arr::to_assoc(['a',1,'b',2]));
  self::assertTrue(Arr::is_assoc(['a'=>1]));
  self::assertFalse(Arr::is_assoc([1,2]));
  self::assertTrue(Arr::is_assoc([2=>1]));
  self::assertFalse(Arr::is_assoc([2=>1],false));
 }
 public function testFlattenRoundTrip(): void {
  $a=['a'=>['b'=>[1,2]],'c'=>3];
  self::assertSame(['a:b:0'=>1,'a:b:1'=>2,'c'=>3],Arr::flatten($a));
  self::assertSame($a,Arr::reverse_flatten(Arr::flatten($a)));
  self::assertSame(['a:b'=>[1,2],'c'=>3],Arr::flatten_assoc($a));
 }
 public function testOddPairsRejected(): void {
  $this->expectException(BadMethodCallException::class);
  Arr::to_assoc(['a']);
 }
 public function testInvalidArrayRejected(): void {
  $this->expectException(InvalidArgumentException::class);
  Arr::get('invalid','key');
 }
}

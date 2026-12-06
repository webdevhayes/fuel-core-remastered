<?php
use PHPUnit\Framework\TestCase;
use Fuel\Core\Arr;
final class ArrayFilteringCoverageTest extends TestCase {
 public function testPrefixAndSuffix(): void {
  $a=['pre_one'=>1,'pre_two'=>2,'other_end'=>3,'plain'=>4];
  self::assertSame(['one'=>1,'two'=>2],Arr::filter_prefixed($a,'pre_'));
  self::assertSame(['pre_one'=>1,'pre_two'=>2],Arr::filter_prefixed($a,'pre_',false));
  self::assertSame(['other_end'=>3,'plain'=>4],Arr::remove_prefixed($a,'pre_'));
  self::assertSame(['other'=>3],Arr::filter_suffixed($a,'_end'));
  self::assertSame(['other_end'=>3],Arr::filter_suffixed($a,'_end',false));
  self::assertSame(['pre_one'=>1,'pre_two'=>2,'plain'=>4],Arr::remove_suffixed($a,'_end'));
  self::assertSame(['plain'=>4],Arr::filter_keys($a,['plain','missing']));
  self::assertSame(['pre_one'=>1,'pre_two'=>2,'other_end'=>3],Arr::filter_keys($a,['plain'],true));
 }
 public function testRecursiveFilter(): void {
  self::assertSame(['nested'=>['keep'=>1]],Arr::filter_recursive(['zero'=>0,'nested'=>['keep'=>1,'drop'=>false]]));
  self::assertSame(['keep'=>1],Arr::filter_recursive(['keep'=>1,'drop'=>2],fn($k)=>$k==='keep',ARRAY_FILTER_USE_KEY));
 }
 public function testInsertion(): void {
  $a=[1,3]; self::assertTrue(Arr::insert($a,2,1)); self::assertSame([1,2,3],$a);
  $a=['a'=>1,'c'=>3]; self::assertTrue(Arr::insert_before_key($a,['b'=>2],'c',true));
  self::assertSame(['a'=>1,'b'=>2,'c'=>3],$a);
  self::assertTrue(Arr::insert_after_key($a,['d'=>4],'c',true));
  self::assertSame(['a'=>1,'b'=>2,'c'=>3,'d'=>4],$a);
  self::assertFalse(Arr::insert_assoc($a,['e'=>5],99));
 }
}

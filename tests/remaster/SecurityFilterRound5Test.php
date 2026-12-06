<?php
namespace Fuel\Core\Tests\Remaster;
use Fuel\Core\Security;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class SecurityFilterRound5Test extends TestCase {
 public static function cases(): array {
  $r=[];foreach(['<b>x</b>','a&b','"quoted"',"'single'",'café','0','','<script>x</script>','a/b','a+b'] as $value)foreach(['scalar','array','nested','object','iterator'] as $shape)$r[]=[$value,$shape];return $r;
 }
 #[DataProvider('cases')]
 public function testOutputEscaping(string $value,string $shape): void {
  $expected=htmlentities($value,ENT_QUOTES,'UTF-8',false);
  switch($shape){
   case 'scalar':self::assertSame($expected,Security::htmlentities($value,ENT_QUOTES,'UTF-8',false));break;
   case 'array':self::assertSame(['v'=>$expected,'n'=>42],Security::htmlentities(['v'=>$value,'n'=>42],ENT_QUOTES,'UTF-8',false));break;
   case 'nested':self::assertSame([['v'=>$expected]],Security::htmlentities([['v'=>$value]],ENT_QUOTES,'UTF-8',false));break;
   case 'object':$o=(object)['v'=>$value];self::assertSame($o,Security::htmlentities($o,ENT_QUOTES,'UTF-8',false));self::assertSame($expected,$o->v);break;
   case 'iterator':$o=new \ArrayIterator(['v'=>$value]);self::assertSame($o,Security::htmlentities($o,ENT_QUOTES,'UTF-8',false));self::assertSame($expected,$o['v']);break;
  }
 }
}

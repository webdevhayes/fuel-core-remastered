<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Arr;
final class RecursiveFilterModeMatrixTest extends TestCase {
 public static function cases(): array {$r=[];foreach([null,false,0,'','0',1,true,'value',[],[1]] as $value)foreach(['keep','drop','0','other','nested'] as $key)$r[]=[$key,$value];return $r;}
 #[DataProvider('cases')]
 public function testModes(string $key,mixed $value): void {$input=[$key=>$value];$normalized=is_array($value)?array_filter($value):$value;self::assertSame($normalized===''?[]:[$key=>$normalized],Arr::filter_recursive($input,static fn($v)=>$v!==''));self::assertSame($key==='drop'?[]:$input,Arr::filter_recursive($input,static fn($k)=>$k!=='drop',ARRAY_FILTER_USE_KEY));self::assertSame($key==='drop'||$value===''?[]:$input,Arr::filter_recursive($input,static fn($v,$k)=>$k!=='drop'&&$v!=='',ARRAY_FILTER_USE_BOTH));}
}

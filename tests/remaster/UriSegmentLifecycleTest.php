<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class UriSegmentLifecycleTest extends TestCase {
 public static function cases(): array {$r=[];foreach(['account/profile','exam/station/42','a//b','search/hello%20world','é/界'] as $path)foreach(['','/','//'] as $edge)foreach([0,1,2,8] as $index)$r[]=[$path,$edge,$index];return $r;}
 #[DataProvider('cases')]
 public function testSegments(string $path,string $edge,int $index): void {
 $uri=new \Fuel\Core\Uri($edge.$path.$edge);$segments=explode('/',$path);
 self::assertSame($path,$uri->get());self::assertSame($path,(string)$uri);self::assertSame($segments,$uri->get_segments());self::assertSame($segments[$index-1]??'fallback',$uri->get_segment($index,static fn()=>'fallback'));
 }
}

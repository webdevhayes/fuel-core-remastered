<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
final class EventLifecycleMatrixTest extends TestCase {
 public static function cases(): array {$r=[];foreach(['array','json','serialized','string','bool','none','unknown'] as $format)foreach([true,false] as $reverse)foreach([true,false] as $append)foreach(['alpha','beta'] as $name)$r[]=[$format,$reverse,$append,$name];return $r;}
 #[DataProvider('cases')]
 public function testLifecycle(string $format,bool $reverse,bool $append,string $name): void {
 $a=static fn($data,$args)=>$data.'A';$b=static fn($data,$args)=>$data.'B';
 $event=\Fuel\Core\Event::forge([$name=>$a]);self::assertTrue($event->has_events($name));self::assertTrue($event->register($name,$b,$append));
 $expected=$append?['xA','xB']:['xB','xA'];if($reverse)$expected=array_reverse($expected);
 $value=match($format){'json'=>json_encode($expected),'serialized'=>serialize($expected),'string'=>implode('',$expected),'bool'=>true,'none'=>null,default=>$expected};
 self::assertSame($value,$event->trigger($name,'x',$format,$reverse));
 self::assertTrue($event->unregister($name,$b));self::assertSame(['xA'],$event->trigger($name,'x','array'));self::assertTrue($event->unregister($name));self::assertFalse($event->has_events($name));self::assertFalse($event->unregister($name));
 }
}

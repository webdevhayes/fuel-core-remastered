<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Cookie;
final class CookieCliMatrixTest extends TestCase {
 public static function values(): array {return [['value',0],['',3600],['0',-1],['é',null]];}
 #[DataProvider('values')]
 public function testCliRejectsSet(string $value,?int $expiry): void {$old=\Fuel::$is_cli;try{\Fuel::$is_cli=true;self::assertFalse(Cookie::set('fixture',$value,$expiry));}finally{\Fuel::$is_cli=$old;}}
 public function testDeleteRemovesLocalValue(): void {$old=$_COOKIE;$cli=\Fuel::$is_cli;try{\Fuel::$is_cli=true;$_COOKIE['fixture']='value';self::assertFalse(Cookie::delete('fixture'));self::assertArrayNotHasKey('fixture',$_COOKIE);}finally{$_COOKIE=$old;\Fuel::$is_cli=$cli;}}
}

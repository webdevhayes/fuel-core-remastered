<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Cookie;
final class CookieReadMatrixTest extends TestCase {
 public static function cases(): array {return [['hello'],['0'],[''],['café']];}
 #[DataProvider('cases')]
 public function testRead(string $value): void {$old=$_COOKIE;try{$_COOKIE['fixture_cookie']=$value;self::assertSame($value,Cookie::get('fixture_cookie','fallback'));}finally{$_COOKIE=$old;}}
 public function testMissing(): void {$old=$_COOKIE;try{unset($_COOKIE['fixture_missing']);self::assertSame('fallback',Cookie::get('fixture_missing','fallback'));}finally{$_COOKIE=$old;}}
}

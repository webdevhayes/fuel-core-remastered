<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Str;
final class StringUtilityCoverageTest extends TestCase {
 public static function randomTypes(): array {return [['numeric','/^[0-9]{20}$/'],['nozero','/^[1-9]{20}$/'],['alpha','/^[a-zA-Z]{20}$/'],['distinct','/^[2345679ACDEFHJKLMNPRSTUVWXYZ]{20}$/'],['hexdec','/^[a-f0-9]{20}$/'],['alnum','/^[a-zA-Z0-9]{20}$/'],['md5','/^[a-f0-9]{32}$/'],['unique','/^[a-f0-9]{32}$/'],['sha1','/^[a-f0-9]{40}$/'],['uuid','/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/']];}
 #[DataProvider('randomTypes')]
 public function testRandomFormats(string $type,string $pattern): void {self::assertMatchesRegularExpression($pattern,Str::random($type,20));}
 public function testRandomBoundaries(): void {self::assertIsInt(Str::random('basic'));self::assertSame('',Str::random('alpha',0));}
 public function testAlternator(): void {$f=Str::alternator('a','b');self::assertSame('a',$f(false));self::assertSame('a',$f());self::assertSame('b',$f());self::assertSame('a',$f());}
 public function testTranslation(): void {self::assertSame('Hello Alice',Str::tr('Hello :name',['name'=>'Alice']));self::assertSame(42,Str::tr(42));}
 public function testJson(): void {self::assertTrue(Str::is_json('null'));self::assertTrue(Str::is_json('{"a":1}'));self::assertFalse(Str::is_json('{'));}
 public function testPrefixSuffix(): void {self::assertTrue(Str::starts_with('Hello','he',true));self::assertFalse(Str::starts_with('Hello','he'));self::assertTrue(Str::ends_with('Hello','LO',true));self::assertFalse(Str::ends_with('Hello','LO'));}
}

<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Inflector;
final class InflectorTransformationMatrixTest extends TestCase {
 public static function camelCases(): array {return [['user_profile','UserProfile'],['api_client','ApiClient'],['single','Single'],['','']];}
 #[DataProvider('camelCases')]
 public function testCamel(string $input,string $expected): void {self::assertSame($expected,Inflector::camelize($input));}
 public static function underscoreCases(): array {return [['UserProfile','user_profile'],['HTTPServer','http_server'],['Version2Value','version2_value'],['ABC','ab_c'],['','']];}
 #[DataProvider('underscoreCases')]
 public function testUnderscore(string $input,string $expected): void {self::assertSame($expected,Inflector::underscore($input));}
 public static function titles(): array {return [['Hello World','Hello-World'],['<b>Hello</b> World','Hello-World'],['Hello &amp; World','Hello-World'],['  Hello / World  ','Hello-World'],['','']];}
 #[DataProvider('titles')]
 public function testFriendlyTitle(string $input,string $expected): void {self::assertSame($expected,Inflector::friendly_title($input));}
 public function testLowercaseTitle(): void {self::assertSame('hello_world',Inflector::friendly_title('Hello World','_',true));}
 public function testModuleName(): void {self::assertSame('User',Inflector::demodulize('Admin::User'));self::assertSame('userid',Inflector::foreign_key('Model_User',false));}
}

<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Inflector;
final class InflectorNamingMatrixTest extends TestCase {
 public static function names(): array {return [['Model_User','users','user_id'],['App\\Model_Post','posts','post_id'],['Model_Category','categories','category_id'],['Person','people','person_id'],['Child','children','child_id']];}
 #[DataProvider('names')]
 public function testNames(string $class,string $table,string $key): void {self::assertSame($table,Inflector::tableize($class));self::assertSame($key,Inflector::foreign_key($class));}
 public static function namespaces(): array {return [['Foo','Foo',''],['App\\Foo','Foo','App\\'],['\\App\\Domain\\Foo','Foo','App\\Domain\\']];}
 #[DataProvider('namespaces')]
 public function testNamespace(string $input,string $class,string $namespace): void {self::assertSame($class,Inflector::denamespace($input));self::assertSame($namespace,Inflector::get_namespace($input));}
 public function testClassify(): void {self::assertSame('User_Profile',Inflector::classify('user_profiles'));self::assertSame('User_Profiles',Inflector::classify('user_profiles',false));self::assertSame('User-Profile',Inflector::words_to_upper('user-profile','-'));}
}

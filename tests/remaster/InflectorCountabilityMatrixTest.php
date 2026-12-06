<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Inflector;
final class InflectorCountabilityMatrixTest extends TestCase {
 public static function nouns(): array {return [['user',true],['post',true],['category',true],['person',true],['equipment',false],['information',false],['rice',false],['fish',false]];}
 #[DataProvider('nouns')]
 public function testCountability(string $noun,bool $expected): void {self::assertSame($expected,Inflector::is_countable($noun));}
}

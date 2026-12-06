<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Arr;
final class ArrayInvalidSearchCoverageTest extends TestCase {
 public static function cases(): array {return [['search',[false,1]],['previous_by_key',[false,'a']],['next_by_key',[false,'a']],['merge',[false,[]]],['merge_assoc',[false,[]]]];}
 #[DataProvider('cases')]
 public function testInvalidCollection(string $method,array $args): void {$this->expectException(InvalidArgumentException::class);Arr::$method(...$args);}
}

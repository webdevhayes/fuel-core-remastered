<?php
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Fuel\Core\Arr;
final class ArrayInvalidArgumentsTest extends TestCase {
 public static function cases(): array {return [['sort',['bad','x']],['merge',[[],false]],['merge_assoc',[[],false]],['replace_key',[false,'a','b']],['search',[[],1,[]]],['search',[[],1,null,true,42]],['sum',[false,'x']],['is_assoc',[false]],['previous_by_value',[false,1]],['next_by_value',[false,1]]];}
 #[DataProvider('cases')]
 public function testInvalidArguments(string $method,array $args): void {$this->expectException(InvalidArgumentException::class);Arr::$method(...$args);}
}

<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidationCompatibilityTest extends TestCase
{
	#[DataProvider('emptyRules')]
	public function testEmptyRulesAcceptValuesWithoutAnInvalidRuleNotice($rules): void
	{
		$validation = \Validation::forge('remaster-empty-'.bin2hex(random_bytes(6)));
		$field = $validation->add_field('name', 'Name', $rules);
		self::assertSame(array(), $field->rules);
		self::assertTrue($validation->run(array('name' => 'Ada')));
		self::assertSame('Ada', $validation->validated('name'));
	}

	public static function emptyRules(): array
	{
		return array('null' => array(null), 'empty string' => array(''), 'empty array' => array(array()));
	}

	public function testStringAndArrayRulesStillRun(): void
	{
		$validation = \Validation::forge('remaster-rules-'.bin2hex(random_bytes(6)));
		$validation->add_field('first', 'First', 'required|min_length[2]');
		$validation->add_field('last', 'Last', array('required', 'min_length[2]'));
		self::assertTrue($validation->run(array('first' => 'Ada', 'last' => 'Lovelace')));
		self::assertFalse($validation->run(array('first' => 'A', 'last' => 'Lovelace')));
	}

	#[DataProvider('invalidRules')]
	public function testInvalidRulesFailBeforeAddingAField($rules): void
	{
		$validation = \Validation::forge('remaster-invalid-'.bin2hex(random_bytes(6)));
		try
		{
			$validation->add_field('name', 'Name', $rules);
			self::fail('An invalid rule type must be rejected.');
		}
		catch (\TypeError $error)
		{
			self::assertFalse($validation->field('name'));
		}
	}

	public static function invalidRules(): array
	{
		return array('integer' => array(1), 'nested array' => array(array(array())), 'null element' => array(array(null)));
	}
}

<?php

namespace Fuel\Core\Tests\Remaster;

use Database_Expression;
use Fuel\Core\Database_PDO_Connection;
use Fuel\Core\Database_Query_Builder_Join;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DatabaseJoinExpressionTest extends TestCase
{
	public static function expressions(): array
	{
		return array(
			'index hint' => array('`users` FORCE INDEX(PRIMARY)', 'INNER JOIN (`users` FORCE INDEX(PRIMARY))'),
			'nested predicate' => array('SELECT id FROM users WHERE id IN (1, 2)', 'INNER JOIN (SELECT id FROM users WHERE id IN (1, 2))'),
			'parenthesized subquery' => array('(SELECT id FROM users)', 'INNER JOIN ((SELECT id FROM users))'),
			'nested subquery' => array('(SELECT COALESCE(MAX(id), 0) AS id FROM users)', 'INNER JOIN ((SELECT COALESCE(MAX(id), 0) AS id FROM users))'),
			'quoted parenthesis' => array("SELECT ')' AS label", "INNER JOIN (SELECT ')' AS label)"),
			'line comment boundary' => array("SELECT 1 AS id -- keep the newline\n", "INNER JOIN (SELECT 1 AS id -- keep the newline\n)"),
		);
	}

	#[DataProvider('expressions')]
	public function testRawJoinExpressionsDoNotLoseTheirParentheses(string $expression, string $expected): void
	{
		$join = new Database_Query_Builder_Join(new Database_Expression($expression), 'INNER');
		self::assertSame($expected, $join->compile(new DatabaseJoinConnectionFixture()));
	}

	public function testRawSubqueryAliasAndJoinConditionRemainQuoted(): void
	{
		$join = new Database_Query_Builder_Join(array(new Database_Expression('SELECT id FROM users WHERE id IN (1, 2)'), 'selected'), 'LEFT');
		$join->on('selected.id', '=', 'users.id');
		self::assertSame(
			'LEFT JOIN (SELECT id FROM users WHERE id IN (1, 2)) AS `selected` ON (`selected`.`id` = `users`.`id`)',
			$join->compile(new DatabaseJoinConnectionFixture())
		);
	}

	public function testOrdinaryTablesStillUseIdentifierQuoting(): void
	{
		$join = new Database_Query_Builder_Join(array('users', 'u'), 'LEFT');
		$join->on('u.id', '=', 'accounts.user_id');
		self::assertSame(
			'LEFT JOIN `users` AS `u` ON (`u`.`id` = `accounts`.`user_id`)',
			$join->compile(new DatabaseJoinConnectionFixture())
		);
	}
}

final class DatabaseJoinConnectionFixture extends Database_PDO_Connection
{
	public function __construct()
	{
		$this->_identifier = '`';
		$this->_config = array('table_prefix' => '');
	}
}

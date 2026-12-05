<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StringCompatibilityTest extends TestCase
{
	#[DataProvider('truncationCases')]
	public function testTruncationPreservesCharacterBoundariesAndMarkup($input, $limit, $html, $expected): void
	{
		self::assertSame($expected, \Str::truncate($input, $limit, '...', $html));
	}

	public static function truncationCases(): array
	{
		return array(
			'plain ASCII' => array('Lorem ipsum dolor sit amet', 15, false, 'Lorem ipsum dol...'),
			'plain Unicode' => array('é🐘漢字abcdef', 3, false, 'é🐘漢...'),
			'nested tags' => array('<p>Hello <strong>world</strong></p>', 8, true, '<p>Hello <strong>wo...</strong></p>'),
			'leading Unicode before a tag' => array('éé<strong>abcd</strong>', 3, true, 'éé<strong>a...</strong>'),
			'Unicode inside an attribute' => array('<p title="é">abc</p>', 2, true, '<p title="é">ab...</p>'),
			'leading Unicode before an entity' => array('éé&amp;rest', 3, true, 'éé&amp;...'),
			'several entities and Unicode' => array('á&amp;bé&amp;cd', 5, true, 'á&amp;bé&amp;...'),
			'Unicode, entity and closing tag' => array('<p>é &amp; déjà</p>', 4, true, '<p>é &amp; ...</p>'),
			'self-closing tag with Unicode attribute' => array('<p><img src="é.png">ab</p>', 1, true, '<p><img src="é.png">a...</p>'),
			'ASCII entity' => array('a&amp;b', 2, true, 'a&amp;...'),
			'unchanged markup' => array('<p>é &amp; <strong>abc</strong></p>', 100, true, '<p>é &amp; <strong>abc</strong></p>'),
			'null plain value' => array(null, 3, false, ''),
			'null HTML value' => array(null, 3, true, ''),
		);
	}

	public function testCustomContinuationDoesNotConsumeTheCharacterLimit(): void
	{
		self::assertSame('é🐘…', \Str::truncate('é🐘abcd', 2, '…'));
	}

	public function testHtmlDetectionAcceptsNullWithoutDeprecation(): void
	{
		self::assertFalse(\Str::is_html(null));
		self::assertFalse(\Str::is_html('é &amp; text'));
		self::assertTrue(\Str::is_html('<b>é</b>'));
	}

	#[DataProvider('invalidStringValues')]
	public function testTruncateRejectsUnsupportedTypes($value): void
	{
		$this->expectException(\TypeError::class);
		\Str::truncate($value, 3);
	}

	#[DataProvider('invalidStringValues')]
	public function testHtmlDetectionRejectsUnsupportedTypes($value): void
	{
		$this->expectException(\TypeError::class);
		\Str::is_html($value);
	}

	public static function invalidStringValues(): array
	{
		return array('array' => array(array()), 'integer' => array(123), 'boolean' => array(false));
	}
}

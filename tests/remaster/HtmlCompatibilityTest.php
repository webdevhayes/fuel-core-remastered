<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HtmlCompatibilityTest extends TestCase
{
	public function testNullAnchorResolvesTheBaseUrl(): void
	{
		self::assertSame('<a href="https://example.test/">Home</a>', \Html::anchor(null, 'Home'));
		self::assertSame(\Html::anchor('', 'Home'), \Html::anchor(null, 'Home'));
	}

	public function testRelativeAnchorsKeepTheirQueryAndAttributes(): void
	{
		self::assertSame(
			'<a class="search" href="https://example.test/search?q=one">Search</a>',
			\Html::anchor('search?q=one', 'Search', array('class' => 'search'))
		);
	}

	public function testAnchorRejectsNonStringInput(): void
	{
		$this->expectException(\TypeError::class);
		\Html::anchor(array());
	}

	public function testMailObfuscationPreservesOrdinaryAddresses(): void
	{
		$output = \Html::mail_to_safe('user@example.test');
		self::assertStringContainsString('var user = "user";', $output);
		self::assertStringContainsString('var server = "example.test";', $output);
		self::assertStringContainsString('user[at]example.test', $output);
	}

	#[DataProvider('invalidEmailStrings')]
	public function testMissingEmailPartsRaiseAnExplicitException($email): void
	{
		$this->expectException(\InvalidArgumentException::class);
		\Html::mail_to_safe($email);
	}

	public static function invalidEmailStrings(): array
	{
		return array(array(''), array('missing-at'), array('@example.test'), array('user@'));
	}

	public function testNullEmailDoesNotBecomeAMalformedJavascriptLink(): void
	{
		$this->expectException(\TypeError::class);
		\Html::mail_to_safe(null);
	}
}

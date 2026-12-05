<?php
declare(strict_types=1);

namespace Fuel\Core\Tests\Remaster;

use Fuel\Core\Escaper;
use PHPUnit\Framework\TestCase;

final class EscaperTest extends TestCase
{
	public function testHtmlTextCannotOpenAnElement(): void
	{
		self::assertSame('&lt;script&gt;&quot;&#039;&amp;', Escaper::html('<script>"\'&'));
		self::assertSame('é café', Escaper::html('é café'));
	}

	public function testAttributePreservesDataWithoutCreatingAnotherAttribute(): void
	{
		$value = '" onmouseover="alert(1)\' <&`';
		$dom = new \DOMDocument();
		$dom->loadHTML('<div data-value="'.Escaper::html_attr($value).'"></div>');
		$element = $dom->getElementsByTagName('div')->item(0);
		self::assertSame(1, $element->attributes->length);
		self::assertSame($value, $element->getAttribute('data-value'));
	}

	public function testJavascriptStringEscapesScriptAndQuoteDelimiters(): void
	{
		$encoded = Escaper::js('</script>"\'&' . "\n\u{2028}");
		self::assertDoesNotMatchRegularExpression('/[<>"\'&\r\n]/', $encoded);
		self::assertStringContainsString('\\x3C', $encoded);
		self::assertStringContainsString('\\u2028', $encoded);
	}

	public function testCssEscapesDeclarationAndMarkupDelimiters(): void
	{
		$encoded = Escaper::css('";}</style><script>');
		self::assertDoesNotMatchRegularExpression('/[";{}<>]/', $encoded);
		self::assertStringContainsString('\\3C ', $encoded);
	}

	public function testUrlEncodesOneComponentRatherThanConstructingAUrl(): void
	{
		self::assertSame('a%2Fb%3Fq%3D%22%26%23%20%C3%A9', Escaper::url('a/b?q="&# é'));
	}

	public function testJsonCannotEndAnInlineScriptAndRoundTripsData(): void
	{
		$value = array('payload' => '</script><script>"\'&', 'text' => "é\u{2028}\u{2029}", 'count' => 2);
		$json = Escaper::json($value);
		self::assertStringNotContainsString('<', $json);
		self::assertStringNotContainsString('>', $json);
		self::assertStringNotContainsString('&', $json);
		self::assertStringContainsString('\\u003C', $json);
		self::assertSame($value, json_decode($json, true, 512, JSON_THROW_ON_ERROR));
	}

	public function testInvalidJsonFailsRatherThanReturningPartialData(): void
	{
		$this->expectException(\JsonException::class);
		Escaper::json(array('bad' => "\xB1"));
	}

	public function testEncodingSelectionDoesNotLeakBetweenCalls(): void
	{
		self::assertSame("\xE9&amp;", Escaper::html("\xE9&", 'ISO-8859-1'));
		self::assertSame('é&amp;', Escaper::html('é&', 'UTF-8'));
	}

	public function testInvalidEncodingFailsExplicitly(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		Escaper::html('value', 'not-an-encoding');
	}

	public function testNonStringInputIsNotSilentlyFlattened(): void
	{
		$this->expectException(\TypeError::class);
		Escaper::html(array('bad'));
	}

	public function testLegacyHtmlEscapingRetainsItsContract(): void
	{
		self::assertSame('&lt;strong&gt;&amp;', e('<strong>&amp;'));
		self::assertSame(array('html' => '&lt;b&gt;'), e(array('html' => '<b>')));
		self::assertSame('&amp;lt;', Escaper::html('&lt;'));
	}
}

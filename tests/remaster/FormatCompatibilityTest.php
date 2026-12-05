<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormatCompatibilityTest extends TestCase
{
	#[DataProvider('xmlFormats')]
	public function testNullXmlRemainsAnEmptyArray($format): void
	{
		self::assertSame(array(), \Format::forge(null, $format)->to_array());
	}

	public static function xmlFormats(): array
	{
		return array(array('xml'), array('xml:ns'));
	}

	public function testNamespacePreservationStillWorks(): void
	{
		$xml = '<root xmlns:x="urn:test"><x:item>value</x:item></root>';
		self::assertSame(
			array('@attributes' => array('xmlns:x' => 'urn:test'), 'x:item' => 'value'),
			\Format::forge($xml, 'xml:ns')->to_array()
		);
	}

	public function testSimpleXmlObjectsRemainSupported(): void
	{
		$xml = new \SimpleXMLElement('<root><item>value</item></root>');
		self::assertSame(array('item' => 'value'), \Format::forge($xml, 'xml')->to_array());
	}

	public function testXmlRejectsUnsupportedInputTypes(): void
	{
		$this->expectException(\TypeError::class);
		\Format::forge(array('item' => 'value'), 'xml:ns');
	}
}

<?php
use PHPUnit\Framework\TestCase;
use Fuel\Core\Str;
final class StringMultibyteCoverageTest extends TestCase {
 public function testMultibytePositions(): void {
  self::assertSame(4,Str::strlen('café','UTF-8'));
  self::assertSame(1,Str::strpos('é猫é','猫',0,'UTF-8'));
  self::assertSame(2,Str::strrpos('é猫é','é',0,'UTF-8'));
  self::assertSame('猫é',Str::substr('é猫é',1,null,'UTF-8'));
  self::assertSame('É',Str::strtoupper('é','UTF-8'));
  self::assertSame('é',Str::strtolower('É','UTF-8'));
 }
 public function testHtmlDetection(): void {self::assertTrue(Str::is_html('<p>text</p>'));self::assertFalse(Str::is_html('plain'));self::assertFalse(Str::is_html(null));}
 public function testInvalidHtmlInput(): void {$this->expectException(TypeError::class);Str::is_html([]);}
 public function testXmlDetection(): void {self::assertTrue(Str::is_xml('<root/>'));self::assertFalse(Str::is_xml('<root>'));libxml_clear_errors();}
}

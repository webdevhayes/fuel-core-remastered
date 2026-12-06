<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormatJsonRoundTripMatrixTest extends TestCase
{
    public static function values(): array
    {
        return [
            [null], [true], [false], [0], [1], [-1], [1.25], [''],
            ['plain'], ['Café'], ['🔒'], ['a,b:c'], ['{brackets}'],
            ['[array]'], ['"quoted"'], ["trailing\\"], ["two\\\\"],
            ["line\nbreak"], ["tab\tvalue"], ['<tag>&'],
            [[]], [[1,2,3]], [['a'=>1,'b'=>false]],
            [['path'=>"C:\\temp\\",'next'=>['a','b']]],
            [['nested'=>['x'=>['y'=>null]]]],
        ];
    }

    #[DataProvider('values')]
    public function testCompactJsonRoundTrip(mixed $value): void
    {
        $json = \Format::forge($value)->to_json();
        self::assertSame($value, json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    }

    #[DataProvider('values')]
    public function testPrettyJsonRoundTrip(mixed $value): void
    {
        $json = \Format::forge($value)->to_json(null, true);
        self::assertIsString($json);
        self::assertSame($value, json_decode($json, true, 512, JSON_THROW_ON_ERROR));
        if (is_array($value) && count($value) > 1) {
            self::assertStringContainsString("\n", $json);
        }
    }
}

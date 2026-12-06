<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InflectorRuleCoverageTest extends TestCase
{
    public static function pluralizeCases(): array
    {
        return [
            'ox' => ['ox', 'oxen'],
            'mouse' => ['mouse', 'mice'],
            'louse' => ['louse', 'lice'],
            'matrix' => ['matrix', 'matrices'],
            'vertex' => ['vertex', 'vertices'],
            'index' => ['index', 'indices'],
            'box' => ['box', 'boxes'],
            'church' => ['church', 'churches'],
            'address' => ['address', 'addresses'],
            'dish' => ['dish', 'dishes'],
            'query' => ['query', 'queries'],
            'hive' => ['hive', 'hives'],
            'wife' => ['wife', 'wives'],
            'half' => ['half', 'halves'],
            'basis' => ['basis', 'bases'],
            'datum' => ['datum', 'data'],
            'person' => ['person', 'people'],
            'woman' => ['woman', 'women'],
            'child' => ['child', 'children'],
            'tomato' => ['tomato', 'tomatoes'],
            'campus' => ['campus', 'campuses'],
            'status' => ['status', 'statuses'],
            'octopus' => ['octopus', 'octopi'],
            'crisis' => ['crisis', 'crises'],
            'equipment' => ['equipment', 'equipment'],
        ];
    }

    #[DataProvider('pluralizeCases')]
    public function testPluralizeRules(string $input, string $expected): void
    {
        self::assertSame($expected, \Inflector::pluralize($input));
    }

    public static function singularizeCases(): array
    {
        return [
            'matrices' => ['matrices', 'matrix'],
            'vertices' => ['vertices', 'vertex'],
            'oxen' => ['oxen', 'ox'],
            'aliases' => ['aliases', 'alias'],
            'crises' => ['crises', 'crisis'],
            'shoes' => ['shoes', 'shoe'],
            'tomatoes' => ['tomatoes', 'tomato'],
            'campuses' => ['campuses', 'campus'],
            'mice' => ['mice', 'mouse'],
            'churches' => ['churches', 'church'],
            'movies' => ['movies', 'movie'],
            'queries' => ['queries', 'query'],
            'halves' => ['halves', 'half'],
            'hives' => ['hives', 'hive'],
            'wives' => ['wives', 'wife'],
            'analyses' => ['analyses', 'analysis'],
            'diagnoses' => ['diagnoses', 'diagnosis'],
            'data' => ['data', 'datum'],
            'people' => ['people', 'person'],
            'women' => ['women', 'woman'],
            'statuses' => ['statuses', 'status'],
            'children' => ['children', 'child'],
            'news' => ['news', 'news'],
            'books' => ['books', 'book'],
            'equipment' => ['equipment', 'equipment'],
        ];
    }

    #[DataProvider('singularizeCases')]
    public function testSingularizeRules(string $input, string $expected): void
    {
        self::assertSame($expected, \Inflector::singularize($input));
    }
}

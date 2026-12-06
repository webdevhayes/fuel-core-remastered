<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;

final class UtilityRemainderCoverageTest extends TestCase
{
    private array $config;
    private string $timezone;
    private string $locale;
    private mixed $display;
    private mixed $fuelTimezone;
    private mixed $input;
    private array $get;
    protected function setUp(): void
    {
        $this->config = [];
        foreach (['base_url', 'index_file', 'url_suffix', 'language'] as $key) $this->config[$key] = \Config::get($key);
        $this->timezone = date_default_timezone_get();
        $this->locale = setlocale(LC_ALL, 0);
        $this->display = \Date::$display_timezone;
        $this->fuelTimezone = \Fuel::$timezone;
        $this->input = (new \ReflectionProperty(\Input::class, 'instance'))->getValue();
        $this->get = $_GET;
        \Config::set('base_url', 'https://example.test/');
        \Config::set('index_file', false);
        \Config::set('url_suffix', false);
        \Config::set('language', 'en');
        \Fuel::$timezone = 'UTC';
        date_default_timezone_set('UTC');
        setlocale(LC_ALL, 'C');
        \Request::reset_request(true);
        \Request::active(null);
    }
    protected function tearDown(): void
    {
        foreach ($this->config as $key => $value) \Config::set($key, $value);
        date_default_timezone_set($this->timezone);
        setlocale(LC_ALL, $this->locale);
        \Date::$display_timezone = $this->display;
        \Fuel::$timezone = $this->fuelTimezone;
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, $this->input);
        $_GET = $this->get;
        \Request::active(null);
        \Request::reset_request(true);
    }
    public function testArrayLookupAcceptsObjectsAndStringableKeys(): void
    {
        $key = new class { public function __toString(): string { return 'name'; } };
        $object = new class extends \ArrayObject { public string $name = 'Alice'; };
        self::assertSame('Alice', \Arr::get($object, $key));
        self::assertSame('fallback', \Arr::get(new \ArrayObject(), 'missing', 'fallback'));
        self::assertFalse(\Arr::key_exists(['name' => 'Alice'], 1));
        self::assertTrue(\Arr::key_exists(['name' => 'Alice'], $key));
    }
    public function testUnknownInsertionAnchorsLeaveArraysUnchanged(): void
    {
        $array = ['first' => 'one'];
        self::assertFalse(\Arr::insert_before_key($array, 'new', 'missing'));
        self::assertFalse(\Arr::insert_before_value($array, 'new', 'missing'));
        self::assertSame(['first' => 'one'], $array);
    }
    public function testMultisortPreservesSparseNumericKeysWhenRequested(): void
    {
        $rows = [7 => ['name' => 'Zulu'], 2 => ['name' => 'alpha'], 9 => ['name' => 'Beta']];
        self::assertSame([2 => ['name' => 'alpha'], 9 => ['name' => 'Beta'], 7 => ['name' => 'Zulu']], \Arr::multisort($rows, ['name' => SORT_ASC], true, false));
    }
    public function testArrayKeyExistenceRejectsNonCollections(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        \Arr::key_exists('not an array', 'key');
    }
    public function testAssociativeRowConversionRejectsNonCollections(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        \Arr::assoc_to_keyval(5, 'id', 'name');
    }
    public function testKeyValueConversionRejectsNonCollections(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        \Arr::keyval_to_assoc(5, 'id', 'name');
    }
    public function testTruncationDoesNotCountEntitiesBeyondTheLimit(): void
    {
        self::assertSame('ab...', \Str::truncate('abcdef &amp; rest', 2));
        self::assertSame('<b>ab...</b>', \Str::truncate('<b>abcdef &amp; rest</b>', 2, '...', true));
    }
    public function testCurrencyFormattingPlacesSymbolsAccordingToRealLocales(): void
    {
        self::assertNotFalse(setlocale(LC_MONETARY, 'en_US.UTF-8', 'en_US.utf8', 'English_United States.1252'), 'Install the en_US.UTF-8 locale to test currency symbols before amounts.');
        self::assertSame('USD1,234.50', \Str::number_format(1234.5, 2, ',', '.', 'USD'));
        self::assertSame('USD-1,234.50', \Str::number_format(-1234.5, 2, ',', '.', 'USD'));
        self::assertNotFalse(setlocale(LC_MONETARY, 'de_DE.UTF-8', 'de_DE.utf8', 'German_Germany.1252'), 'Install the de_DE.UTF-8 locale to test currency symbols after amounts.');
        self::assertSame('1.234,50 EUR', \Str::number_format(1234.5, 2, '.', ',', 'EUR'));
        self::assertSame('-1.234,50 EUR', \Str::number_format(-1234.5, 2, '.', ',', 'EUR'));
    }
    public function testDateTimeInputAndDisplayTimezonePreserveTheServerTimezone(): void
    {
        $date = \Date::forge(new \DateTime('2020-01-02 03:04:05', new \DateTimeZone('UTC')), 'UTC', '%Y-%m-%d');
        self::assertSame('2020-01-02', (string) $date);
        self::assertSame('%Y-%m-%d', $date->get_pattern());
        self::assertSame('Asia/Tokyo', \Date::display_timezone('Asia/Tokyo'));
        self::assertSame('Asia/Tokyo', \Date::display_timezone());
        self::assertSame('2020-01-02 12:04', $date->format('%Y-%m-%d %H:%M', true));
        self::assertSame('UTC', date_default_timezone_get());
        self::assertSame('JST', $date->get_timezone_abbr(true));
        self::assertSame('UTC', $date->get_timezone_abbr());
        self::assertSame('UTC', date_default_timezone_get());
        $now = \Date::time('UTC')->get_timestamp();
        self::assertEqualsWithDelta(time(), $now, 2);
    }
    public function testDateParsingRejectsUnrecognizedInputAndCorrectsTimezoneOffsets(): void
    {
        $date = \Date::create_from_string('2020-01-02 03:04:05 +0200', '%Y-%m-%d %H:%M:%S %z');
        self::assertSame('2020-01-02 01:04:05', $date->format('%Y-%m-%d %H:%M:%S'));
        self::assertSame('2000-01-02', \Date::create_from_string('1899-01-02', '%Y-%m-%d')->format('%Y-%m-%d'));
        $this->expectException(\UnexpectedValueException::class);
        \Date::create_from_string('invalid', '%Y-%m-%d');
    }
    public function testTimeAgoAcceptsDateObjectsAndConfiguredDateStrings(): void
    {
        self::assertSame('1 hour ago', \Date::time_ago(\Date::forge(0), \Date::forge(3600)));
        $old = \Config::get('date.patterns.local');
        \Config::set('date.patterns.local', '%Y-%m-%d %H:%M:%S');
        try { self::assertSame('2 minutes ago', \Date::time_ago('2020-01-02 03:00:00', '2020-01-02 03:02:00')); }
        finally { \Config::set('date.patterns.local', $old); }
        self::assertMatchesRegularExpression('/^\d+ seconds? ago$/', \Date::time_ago(time(), null, 'second'));
    }
    public function testStrptimeReturnsCalendarFieldsAndUsesItsTrailingInputFallback(): void
    {
        self::assertFalse(\Date::strptime('2020-02-31', '%Y-%m-%d'));
        $parsed = \Date::strptime('2020-01-02 03:04:05 trailing', '%Y-%m-%d %H:%M:%S');
        self::assertSame(120, $parsed['tm_year']);
        self::assertSame(0, $parsed['tm_mon']);
        self::assertSame(2, $parsed['tm_mday']);
        self::assertSame(3, $parsed['tm_hour']);
        self::assertSame(4, $parsed['tm_min']);
        self::assertSame(5, $parsed['tm_sec']);
        self::assertSame('', $parsed['unparsed']);
        self::assertSame(0, \Date::strptime('2020-01-02T03:04:05', '%Y-%m-%dT%H:%M:%S')['tm_mon']);
    }
    public function testStrftimeSupportsPaddedFieldsWeekNumbersEscapesAndDateObjects(): void
    {
        self::assertNotFalse(setlocale(LC_TIME, 'en_US.UTF-8', 'en_US.utf8'));
        $date = new \DateTimeImmutable('2020-01-02 03:04:05', new \DateTimeZone('UTC'));
        self::assertSame(' 2|002|00|00|20|20| 3| 3|2020|2020|03|04|05', \Date::strftime('%e|%j|%U|%W|%C|%g|%k|%l|%G|%Y|%H|%M|%S', $date));
        self::assertSame("line\n\t%", \Date::strftime('line%n%t%%', $date));
        self::assertSame('2020-01-02', \Date::strftime('%F', '2020-01-02'));
        self::assertSame(gmdate('Y'), \Date::strftime('%Y'));
        self::assertSame('Thu|Thursday|Jan|January|Jan', \Date::strftime('%a|%A|%b|%B|%h', $date));
        self::assertMatchesRegularExpression('/^January 2, 2020.*0?3:04/', \Date::strftime('%c', $date));
        self::assertSame('January 2, 2020', \Date::strftime('%Q', $date));
        self::assertSame('1/2/20', \Date::strftime('%x', $date));
        self::assertMatchesRegularExpression('/^0?3:04:05/', \Date::strftime('%X', $date));
    }
    public function testStrftimeRejectsInvalidTimestampTypes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        \Date::strftime('%F', []);
    }
    public function testStrftimeRejectsUnknownFormatTokens(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        \Date::strftime('%J', 0);
    }
    public function testUriStaticAccessorsUseTheActiveRequestAndHandleNoRequest(): void
    {
        self::assertSame([], (new \Uri(''))->get_segments());
        self::assertNull(\Uri::segment(1));
        self::assertNull(\Uri::segments());
        self::assertNull(\Uri::string());
        $request = \Request::forge('name/Alice/flag', false);
        \Request::active($request);
        self::assertSame('Alice', \Uri::segment(2));
        self::assertSame(['name', 'Alice', 'flag'], \Uri::segments());
        self::assertSame('name/Alice/flag', \Uri::string());
        self::assertSame(['name' => 'Alice', 'flag' => null], \Uri::to_assoc());
        self::assertSame('name/Alice/flag', (string) $request->uri);
        self::assertSame('default', $request->uri->get_segment(9, static fn () => 'default'));
        self::assertSame('https://example.test/name/Alice/flag', \Uri::current());
        self::assertSame('https://example.test/name/Alice/flag', \Uri::main());
    }
    public function testUriWildcardReplacementPreservesTheUrlAndCanForceScheme(): void
    {
        \Request::active(\Request::forge('catalog/books/42', false));
        self::assertSame('https://other.test/catalog/books/42?sort=asc#top', \Uri::segment_replace('http://other.test/*/*/*?sort=asc#top', true));
        self::assertSame('catalog/prefix-books', \Uri::segment_replace('*/prefix-*'));
        self::assertSame('http://other.test/catalog', \Uri::segment_replace('https://other.test/*', false));
        $this->expectException(\OutOfBoundsException::class);
        \Uri::segment_replace('*/*/*/*');
    }
    public function testUriQueryUpdatesMergeInputAndSupportRawQueryStrings(): void
    {
        $_GET = ['sort' => 'name', 'page' => 2];
        $request = \Request::forge('items', false);
        \Request::active($request);
        self::assertSame('https://example.test/items?sort=name&page=3', \Uri::update_query_string('page', 3));
        self::assertSame('https://example.test/items?sort=name&page=4', \Uri::update_query_string(['page' => 4]));
        self::assertSame('https://example.test/items?x=1&y=2', \Uri::create('items?x=1', [], 'y=2'));
    }
    public function testUriConstructorStillWorksWithProfilingEnabled(): void
    {
        $profiling = \Fuel::$profiling;
        try {
            \Fuel::$profiling = true;
            self::assertSame(['one', 'two'], (new \Uri('one/two'))->get_segments());
        } finally { \Fuel::$profiling = $profiling; }
    }
}

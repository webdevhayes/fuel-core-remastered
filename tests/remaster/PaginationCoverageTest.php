<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;

final class PaginationCoverageTest extends TestCase
{
    private array $saved = [];
    private array $get;
    private mixed $base;
    private mixed $input;
    protected function setUp(): void
    {
        foreach (['_instances', '_instance'] as $key) {
            $p = new \ReflectionProperty(\Pagination::class, $key);
            $this->saved[$key] = $p->getValue();
            $p->setValue(null, $key === '_instances' ? [] : null);
        }
        $this->get = $_GET;
        $this->input = (new \ReflectionProperty(\Input::class, "instance"))->getValue();
        $this->base = \Config::get('base_url');
        $_GET = [];
        \Config::set('base_url', 'https://example.test/');
        \Request::reset_request(true);
        \Request::active(null);
    }
    protected function tearDown(): void
    {
        foreach ($this->saved as $key => $value) (new \ReflectionProperty(\Pagination::class, $key))->setValue(null, $value);
        $_GET = $this->get;
        (new \ReflectionProperty(\Input::class, "instance"))->setValue(null, $this->input);
        \Config::set('base_url', $this->base);
        \Request::reset_request(true);
        \Request::active(null);
    }
    private function pager(array $config = []): \Pagination
    {
        return new \Pagination($config + ['current_page' => 5, 'total_items' => 100, 'per_page' => 10, 'pagination_url' => 'https://example.test/items/{page}', 'uri_segment' => 'page', 'num_links' => 3]);
    }
    public function testRawLinksAndOffsetsAtFirstMiddleAndLastPages(): void
    {
        $p = $this->pager(['show_first' => true, 'show_last' => true]);
        self::assertSame(10, $p->total_pages);
        self::assertSame(40, $p->offset);
        $raw = $p->render(true);
        self::assertSame(['uri' => 'https://example.test/items/1', 'title' => '&laquo;&laquo;', 'type' => 'first'], $raw['first']);
        self::assertSame('https://example.test/items/4', $raw['previous']['uri']);
        self::assertSame('https://example.test/items/6', $raw['next']['uri']);
        self::assertSame('https://example.test/items/10', $raw['last']['uri']);
        self::assertSame([4, 5, 6], array_column(array_filter($raw, 'is_int', ARRAY_FILTER_USE_KEY), 'title'));
        self::assertSame('active', $raw[1]['type']);
        self::assertStringContainsString('class="pagination"', (string) $p);
        $p->current_page = 1;
        $raw = $p->render(true);
        self::assertSame('first-inactive', $raw['first']['type']);
        self::assertSame('previous-inactive', $raw['previous']['type']);
        self::assertSame([1, 2, 3], array_column(array_filter($raw, 'is_int', ARRAY_FILTER_USE_KEY), 'title'));
        $p->current_page = 2;
        self::assertSame('https://example.test/items/1', $p->render(true)['previous']['uri']);
        $p->current_page = 100;
        self::assertSame(90, $p->offset);
        $raw = $p->render(true);
        self::assertSame('next-inactive', $raw['next']['type']);
        self::assertSame('last-inactive', $raw['last']['type']);
        self::assertSame([8, 9, 10], array_column(array_filter($raw, 'is_int', ARRAY_FILTER_USE_KEY), 'title'));
    }
    public function testSinglePageSuppressesAllNavigation(): void
    {
        $p = $this->pager(['total_items' => 1]);
        self::assertSame('', $p->render());
        self::assertSame([], $p->render(true));
        self::assertSame('', $p->pages_render());
        self::assertSame('', $p->next());
        self::assertSame('', $p->previous());
        self::assertSame('', $p->first());
        self::assertSame('', $p->last());
    }
    public function testValidationAndBatchUpdatesRecalculateCounters(): void
    {
        $p = $this->pager();
        $p->__set(['per_page' => 2.5, 'total_items' => 2.5, 'uri_segment' => 2.5, 'show_first' => 1, 'show_last' => 0, 'link_offset' => 150, 'num_links' => 0]);
        self::assertSame(1, $p->per_page);
        self::assertSame(0, $p->total_items);
        self::assertSame(1, $p->uri_segment);
        self::assertTrue($p->show_first);
        self::assertFalse($p->show_last);
        self::assertSame(0.99, $p->link_offset);
        self::assertSame(1, $p->num_links);
        $p->{'active-link'} = '<b>{page}</b>';
        self::assertStringContainsString('<b>5</b>', $p->pages_render());
        self::assertSame('<b>{page}</b>', $p->{'active-link'});
        self::assertNull($p->unknown);
        $p->unknown = 'ignored';
        self::assertNull($p->unknown);
        $p->link_offset = 0;
        self::assertSame(0.01, $p->link_offset);
    }
    public function testStaticLegacyMethodsShareTheDefaultInstance(): void
    {
        \Request::forge("items/1", false);
        $default = \Pagination::instance();
        self::assertSame($default, \Pagination::instance('default'));
        self::assertFalse(\Pagination::instance('absent'));
        \Pagination::set_config(['uri_segment' => 'page', 'total_items' => 20, 'per_page' => 10, 'current_page' => 1, 'pagination_url' => '/items/{page}']);
        self::assertSame(2, \Pagination::get('total_pages'));
        self::assertStringContainsString('/items/2', \Pagination::create_links());
        self::assertStringContainsString('/items/2', \Pagination::page_links());
        self::assertStringContainsString('/items/2', \Pagination::next_link());
        self::assertStringContainsString('previous-inactive', \Pagination::prev_link());
        $this->expectException(\BadMethodCallException::class);
        \Pagination::nonexistent();
    }
    public function testNamedTemplatesAndFactories(): void
    {
        $old = \Config::get('pagination.coverage');
        \Config::set('pagination.coverage', ['current_page' => 1, 'uri_segment' => 'p', 'total_items' => 20, 'per_page' => 10]);
        try {
            $p = \Pagination::forge('coverage', 'coverage');
            self::assertSame(2, $p->total_pages);
            self::assertSame($p, \Pagination::forge('coverage', []));
            self::assertSame($p, \Pagination::instance('coverage'));
        } finally { \Config::set('pagination.coverage', $old); }
    }
    public function testQueryAndSegmentLinksPreserveExistingUrlParts(): void
    {
        $p = $this->pager(['pagination_url' => 'https://example.test:8443/items?sort=name', 'uri_segment' => 'p']);
        self::assertSame('https://example.test:8443/items?sort=name&amp;p=6', $p->render(true)['next']['uri']);
        $p = $this->pager(['pagination_url' => 'https://example.test/items/5?sort=name', 'uri_segment' => 2]);
        self::assertSame('https://example.test/items/6?sort=name', $p->render(true)['next']['uri']);
        $p = $this->pager(['pagination_url' => '/items/5#list', 'uri_segment' => 2]);
        self::assertSame('/items/6#list', $p->render(true)['next']['uri']);
        $p = $this->pager(['pagination_url' => 'https://example.test', 'uri_segment' => 1]);
        self::assertSame('https://example.test/6', $p->render(true)['next']['uri']);
    }
    public function testMissingSegmentsCannotBeInvented(): void
    {
        $p = $this->pager(['pagination_url' => '/items', 'uri_segment' => 4]);
        $this->expectException(\RuntimeException::class);
        $p->render();
    }
    public function testCurrentPageIsReadFromQueryOrRequestAndDefaultsAreBounded(): void
    {
        \Request::forge('items/4', false);
        $_GET = ['p' => '3', 'sort' => 'name'];
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, new \Input_Instance());
        $p = new \Pagination(['uri_segment' => 'p', 'total_pages' => 5]);
        self::assertSame(3, $p->current_page);
        self::assertStringContainsString('p=4', $p->render(true)['next']['uri']);
        $p = new \Pagination(['uri_segment' => 2, 'total_pages' => 5]);
        self::assertSame(4, $p->current_page);
        $_GET['p'] = 'invalid';
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, new \Input_Instance());
        self::assertSame(1, (new \Pagination(['uri_segment' => 'p', 'total_pages' => 5]))->current_page);
        $_GET['p'] = '0';
        (new \ReflectionProperty(\Input::class, 'instance'))->setValue(null, new \Input_Instance());
        foreach (['first' => 1, 'last' => 5, 3 => 3] as $default => $expected) {
            self::assertSame($expected, (new \Pagination(['uri_segment' => 'p', 'total_pages' => 5, 'default_page' => $default]))->current_page);
        }
    }
}

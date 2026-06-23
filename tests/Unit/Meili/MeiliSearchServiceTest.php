<?php

namespace Tests\Unit\Meili;

use App\Services\Meili\MeiliSearchService;
use PHPUnit\Framework\TestCase;

class MeiliSearchServiceTest extends TestCase
{
    public function test_search_options_contain_limit_only_when_no_table_filter(): void
    {
        $this->assertSame(
            ['limit' => 10],
            MeiliSearchService::buildSearchOptions(10, null)
        );
    }

    public function test_search_options_add_table_name_filter_when_given(): void
    {
        $this->assertSame(
            ['limit' => 5, 'filter' => "table_name = 'products'"],
            MeiliSearchService::buildSearchOptions(5, 'products')
        );
    }

    public function test_map_hits_keeps_only_table_name_value_id_and_label(): void
    {
        $rawHits = [
            ['id' => 'products__42', 'value_id' => 42, 'table_name' => 'products', 'table_label' => 'SP', 'label' => 'iPhone', 'fields' => ['ten' => 'iPhone']],
        ];

        $this->assertSame(
            [['table_name' => 'products', 'value_id' => 42, 'label' => 'iPhone']],
            MeiliSearchService::mapHits($rawHits)
        );
    }

    public function test_map_hits_tolerates_missing_keys(): void
    {
        $this->assertSame(
            [['table_name' => null, 'value_id' => null, 'label' => null]],
            MeiliSearchService::mapHits([[]])
        );
    }

    public function test_table_search_options_use_page_and_filter(): void
    {
        $this->assertSame(
            ['filter' => "table_name = 'products'", 'hitsPerPage' => 5, 'page' => 2],
            MeiliSearchService::buildTableSearchOptions('products', 5, 2)
        );
    }

    public function test_pick_highlight_prefers_label_when_label_is_highlighted(): void
    {
        $formatted = [
            'label' => 'invoice <em>budget</em> release',
            'fields' => ['po' => 'PO-123'],
        ];

        $this->assertSame(
            'invoice <em>budget</em> release',
            MeiliSearchService::pickHighlightedSnippet($formatted)
        );
    }

    public function test_pick_highlight_falls_back_to_field_when_only_field_matches(): void
    {
        $formatted = [
            'label' => 'iPhone 15',
            'fields' => ['code' => 'no-match', 'po' => '<em>PO</em>-123'],
        ];

        $this->assertSame(
            '<em>PO</em>-123',
            MeiliSearchService::pickHighlightedSnippet($formatted)
        );
    }

    public function test_pick_highlight_returns_label_when_nothing_highlighted(): void
    {
        $formatted = ['label' => 'iPhone 15', 'fields' => ['po' => 'PO-123']];

        $this->assertSame('iPhone 15', MeiliSearchService::pickHighlightedSnippet($formatted));
    }

    public function test_sort_facets_descending_by_count(): void
    {
        $this->assertSame(
            [['table' => 'b', 'count' => 10], ['table' => 'a', 'count' => 3], ['table' => 'c', 'count' => 1]],
            MeiliSearchService::sortFacets(['a' => 3, 'b' => 10, 'c' => 1])
        );
    }

    public function test_sort_facets_empty(): void
    {
        $this->assertSame([], MeiliSearchService::sortFacets([]));
    }
}

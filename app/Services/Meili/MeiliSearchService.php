<?php

namespace App\Services\Meili;

use Meilisearch\Client;

/**
 * Global search qua Meilisearch: MỘT query tới index gộp "exment_global".
 */
class MeiliSearchService
{
    public function __construct(
        private Client $client,
        private string $indexName
    ) {
    }

    /**
     * Tìm kiếm toàn hệ thống.
     *
     * @return array<int,array{table_name:?string,value_id:mixed,label:?string}>
     */
    public function search(string $q, int $limit = 10, ?string $tableName = null): array
    {
        $result = $this->client->index($this->indexName)
            ->search($q, self::buildSearchOptions($limit, $tableName));

        return self::mapHits($result->getHits());
    }

    /**
     * Tìm trong MỘT bảng, có phân trang (cho trang kết quả đầy đủ).
     *
     * @return array{ids:array<int,mixed>, total:int}
     */
    public function searchTablePaginated(string $q, string $tableName, int $perPage, int $page): array
    {
        $result = $this->client->index($this->indexName)
            ->search($q, self::buildTableSearchOptions($tableName, $perPage, $page));

        $ids = array_map(fn ($hit) => $hit['value_id'] ?? null, $result->getHits());

        return ['ids' => array_values(array_filter($ids, fn ($id) => $id !== null)), 'total' => (int) $result->getTotalHits()];
    }

    /**
     * Build tham số search phân trang theo bảng (logic thuần).
     *
     * @return array<string,mixed>
     */
    public static function buildTableSearchOptions(string $tableName, int $perPage, int $page): array
    {
        return [
            'filter' => "table_name = '{$tableName}'",
            'hitsPerPage' => $perPage,
            'page' => $page,
        ];
    }

    /**
     * Build tham số search cho Meilisearch (logic thuần).
     *
     * @return array<string,mixed>
     */
    public static function buildSearchOptions(int $limit, ?string $tableName): array
    {
        $options = ['limit' => $limit];

        if ($tableName !== null && $tableName !== '') {
            $options['filter'] = "table_name = '{$tableName}'";
        }

        return $options;
    }

    /**
     * Rút gọn hits của Meilisearch về đúng các field cần (logic thuần).
     *
     * @param  array<int,array<string,mixed>>  $hits
     * @return array<int,array{table_name:?string,value_id:mixed,label:?string}>
     */
    public static function mapHits(array $hits): array
    {
        return array_map(function ($hit) {
            return [
                'table_name' => $hit['table_name'] ?? null,
                'value_id' => $hit['value_id'] ?? null,
                'label' => $hit['label'] ?? null,
            ];
        }, $hits);
    }

    // ---- Highlight (bôi đậm từ khoá) ----

    /**
     * Search có highlight: trả thêm 'snippet' (đoạn chứa từ khoá đã bôi đậm).
     *
     * @return array<int,array{table_name:?string,value_id:mixed,label:?string,snippet:string}>
     */
    public function searchHighlighted(string $q, int $limit = 10): array
    {
        $result = $this->client->index($this->indexName)->search($q, [
            'limit' => $limit,
            'attributesToHighlight' => ['*'],
            'highlightPreTag' => '<em>',
            'highlightPostTag' => '</em>',
        ]);

        return array_map(function ($hit) {
            return [
                'table_name' => $hit['table_name'] ?? null,
                'value_id' => $hit['value_id'] ?? null,
                'label' => $hit['label'] ?? null,
                'snippet' => self::pickHighlightedSnippet($hit['_formatted'] ?? []),
            ];
        }, $result->getHits());
    }

    /**
     * Chọn đoạn highlight để hiển thị (logic thuần): ưu tiên label, nếu label
     * không khớp thì lấy field đầu tiên có chứa từ khoá được bôi đậm.
     *
     * @param  array<string,mixed>  $formatted  _formatted của hit
     */
    public static function pickHighlightedSnippet(array $formatted, string $preTag = '<em>'): string
    {
        $label = (string) ($formatted['label'] ?? '');
        if ($label !== '' && strpos($label, $preTag) !== false) {
            return $label;
        }

        foreach (($formatted['fields'] ?? []) as $value) {
            if (is_string($value) && strpos($value, $preTag) !== false) {
                return $value;
            }
        }

        return $label;
    }

    // ---- Facet (đếm theo bảng) ----

    /**
     * Đếm số kết quả theo từng bảng (table_name) cho từ khoá $q.
     *
     * @return array<int,array{table:string,count:int}>
     */
    public function searchFacets(string $q): array
    {
        $result = $this->client->index($this->indexName)->search($q, [
            'limit' => 0,
            'facets' => ['table_name'],
        ]);

        $distribution = $result->getFacetDistribution()['table_name'] ?? [];

        return self::sortFacets($distribution);
    }

    /**
     * Sắp xếp facet distribution theo số lượng giảm dần (logic thuần).
     *
     * @param  array<string,int>  $distribution  [table_name => count]
     * @return array<int,array{table:string,count:int}>
     */
    public static function sortFacets(array $distribution): array
    {
        $facets = [];
        foreach ($distribution as $table => $count) {
            $facets[] = ['table' => (string) $table, 'count' => (int) $count];
        }

        usort($facets, function ($a, $b) {
            return $b['count'] <=> $a['count'];
        });

        return $facets;
    }
}

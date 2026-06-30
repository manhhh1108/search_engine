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
     * Meilisearch có sẵn sàng không (dùng cho health-check / quyết định fallback).
     * Bắt mọi lỗi -> trả false thay vì ném.
     */
    public function isAvailable(): bool
    {
        try {
            return $this->client->isHealthy();
        } catch (\Throwable $e) {
            return false;
        }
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
    public function searchTablePaginated(string $q, string $tableName, int $perPage, int $page, array $filters = []): array
    {
        $result = $this->client->index($this->indexName)
            ->search($q, self::buildTableSearchOptions($tableName, $perPage, $page, $filters));

        $ids = array_map(fn ($hit) => $hit['value_id'] ?? null, $result->getHits());

        return ['ids' => array_values(array_filter($ids, fn ($id) => $id !== null)), 'total' => (int) $result->getTotalHits()];
    }

    /**
     * Build tham số search phân trang theo bảng (logic thuần).
     * $filters: ['date_from'=>unix, 'date_to'=>unix, 'users'=>int[]].
     *
     * @return array<string,mixed>
     */
    public static function buildTableSearchOptions(string $tableName, int $perPage, int $page, array $filters = []): array
    {
        return [
            'filter' => self::buildFilterExpression($tableName, $filters),
            'hitsPerPage' => $perPage,
            'page' => $page,
        ];
    }

    /**
     * Dựng biểu thức filter Meili: bảng + khoảng ngày + người tạo.
     * $tableName null -> không ràng bảng (dùng cho facet toàn hệ thống).
     *
     * @param array{date_from?:?int,date_to?:?int,users?:array<int,int>} $filters
     */
    public static function buildFilterExpression(?string $tableName, array $filters): string
    {
        $parts = [];

        if ($tableName !== null && $tableName !== '') {
            $escaped = str_replace('"', '\\"', $tableName);
            $parts[] = 'table_name = "' . $escaped . '"';
        }

        $from = $filters['date_from'] ?? null;
        if ($from !== null && $from !== '') {
            $parts[] = 'f_date >= ' . (int) $from;
        }
        $to = $filters['date_to'] ?? null;
        if ($to !== null && $to !== '') {
            $parts[] = 'f_date <= ' . (int) $to;
        }

        $users = $filters['users'] ?? [];
        if (!empty($users)) {
            $ids = implode(', ', array_map('intval', $users));
            $parts[] = 'f_user IN [' . $ids . ']';
        }

        // facets: nhóm theo cột -> OR trong cột, AND giữa cột.
        foreach (self::buildFacetClauses($filters['facets'] ?? []) as $clause) {
            $parts[] = $clause;
        }

        return implode(' AND ', $parts);
    }

    /**
     * Tách token "cột=giá_trị" theo dấu '=' đầu tiên.
     *
     * @return array{col:string,value:string}
     */
    public static function parseFacetToken(string $token): array
    {
        $pos = strpos($token, '=');
        if ($pos === false) {
            return ['col' => $token, 'value' => ''];
        }

        return ['col' => substr($token, 0, $pos), 'value' => substr($token, $pos + 1)];
    }

    /**
     * Gom token theo cột -> mỗi cột 1 clause `facets IN [...]`.
     * (OR trong cùng cột, AND giữa các cột khi nối bằng AND ở buildFilterExpression.)
     *
     * @param array<int,string> $tokens
     * @return array<int,string>
     */
    public static function buildFacetClauses(array $tokens): array
    {
        $byCol = [];
        foreach ($tokens as $t) {
            $col = self::parseFacetToken($t)['col'];
            $escaped = str_replace('"', '\\"', $t);
            $byCol[$col][] = '"' . $escaped . '"';
        }

        $clauses = [];
        foreach ($byCol as $vals) {
            $clauses[] = 'facets IN [' . implode(', ', $vals) . ']';
        }

        return $clauses;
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
     * Đếm số kết quả theo người tạo (f_user) cho từ khoá $q,
     * có áp filter hiện tại (vd khoảng ngày). Trả [user_id => count] giảm dần.
     *
     * @param array{date_from?:?int,date_to?:?int,users?:array<int,int>} $filters
     * @return array<int|string,int>
     */
    public function searchUserFacets(string $q, array $filters = []): array
    {
        $opts = ['limit' => 0, 'facets' => ['f_user']];
        $expr = self::buildFilterExpression(null, $filters);
        if ($expr !== '') {
            $opts['filter'] = $expr;
        }

        $result = $this->client->index($this->indexName)->search($q, $opts);
        $dist = $result->getFacetDistribution()['f_user'] ?? [];
        arsort($dist);

        return $dist;
    }

    /**
     * Phân phối facets["cột=giá_trị"] cho từ khoá $q (áp filter ngày/người),
     * trả [token => count] giảm dần. Dùng dựng nhóm checkbox trạng thái/phân loại.
     *
     * @param array{date_from?:?int,date_to?:?int,users?:array<int,int>} $filters
     * @return array<string,int>
     */
    public function searchFacetValues(string $q, ?string $tableName, array $filters = []): array
    {
        $opts = ['limit' => 0, 'facets' => ['facets']];
        $expr = self::buildFilterExpression($tableName, $filters);
        if ($expr !== '') {
            $opts['filter'] = $expr;
        }

        $result = $this->client->index($this->indexName)->search($q, $opts);
        $dist = $result->getFacetDistribution()['facets'] ?? [];
        arsort($dist);

        return $dist;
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

    /**
     * Giữ lại hit mà value_id nằm trong tập id truy cập được của bảng đó
     * (tập này do query có global scope của Exment trả về), giữ nguyên thứ tự,
     * cắt theo $limit.
     *
     * @param array<int,array<string,mixed>> $hits
     * @param array<string,array<int|string,bool>> $accessibleSets  table_name => [id => true]
     * @return array<int,array<string,mixed>>
     */
    public static function filterAccessibleHits(array $hits, array $accessibleSets, int $limit): array
    {
        $out = [];
        foreach ($hits as $hit) {
            $table = $hit['table_name'] ?? null;
            $id = $hit['value_id'] ?? null;
            if ($table === null || $id === null) {
                continue;
            }
            if (!isset($accessibleSets[$table][$id])) {
                continue;
            }
            $out[] = $hit;
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }
}

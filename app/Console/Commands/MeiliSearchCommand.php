<?php

namespace App\Console\Commands;

use App\Services\Meili\MeiliClientFactory;
use App\Services\Meili\MeiliSearchService;
use Illuminate\Console\Command;

class MeiliSearchCommand extends Command
{
    protected $signature = 'meili:search {query : Từ khoá tìm kiếm}
        {--limit=10 : Số kết quả tối đa}
        {--table= : Lọc theo table_name}
        {--highlight : Hiện đoạn khớp được bôi đậm}
        {--facets : Đếm số kết quả theo từng bảng}';

    protected $description = 'Tìm kiếm global qua Meilisearch (verify tích hợp) + đo thời gian';

    public function handle(): int
    {
        $client = MeiliClientFactory::make();

        try {
            $client->health();
        } catch (\Throwable $e) {
            $this->error('Không kết nối được Meilisearch (' . config('meilisearch.host') . '): ' . $e->getMessage());
            return self::FAILURE;
        }

        $service = new MeiliSearchService($client, config('meilisearch.index'));

        $q = (string) $this->argument('query');
        $limit = (int) $this->option('limit');
        $table = $this->option('table') ?: null;

        $start = microtime(true);
        if ($this->option('highlight')) {
            $hits = $service->searchHighlighted($q, $limit);
        } else {
            $hits = $service->search($q, $limit, $table);
        }
        $elapsedMs = (microtime(true) - $start) * 1000;

        // Facet: đếm theo bảng (#2).
        if ($this->option('facets')) {
            $facets = $service->searchFacets($q);
            $this->info(sprintf('Số kết quả theo bảng cho "%s":', $q));
            $this->table(
                ['bảng', 'số kết quả'],
                array_map(fn ($f) => [$f['table'], $f['count']], $facets)
            );
            $this->newLine();
        }

        if (empty($hits)) {
            $this->warn(sprintf('Không có kết quả cho "%s" (%.2f ms).', $q, $elapsedMs));
            return self::SUCCESS;
        }

        $this->info(sprintf('%d kết quả cho "%s" (%.2f ms):', count($hits), $q, $elapsedMs));

        if ($this->option('highlight')) {
            // Hiện snippet, đổi <em>..</em> thành [..] cho dễ nhìn trên terminal (#1).
            $this->table(
                ['table_name', 'value_id', 'đoạn khớp (highlight)'],
                array_map(function ($h) {
                    $snippet = str_replace(['<em>', '</em>'], ['[', ']'], $h['snippet']);
                    return [$h['table_name'], $h['value_id'], $snippet];
                }, $hits)
            );
        } else {
            $this->table(
                ['table_name', 'value_id', 'label'],
                array_map(fn ($h) => [$h['table_name'], $h['value_id'], $h['label']], $hits)
            );
        }

        return self::SUCCESS;
    }
}

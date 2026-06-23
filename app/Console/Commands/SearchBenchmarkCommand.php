<?php

namespace App\Console\Commands;

use App\Services\Meili\BenchmarkStats;
use App\Services\Meili\DocumentMapper;
use App\Services\Meili\ExmentIndexer;
use App\Services\Meili\MeiliClientFactory;
use App\Services\Meili\MeiliSearchService;
use Illuminate\Console\Command;

/**
 * Benchmark global search: đường MySQL (vòng lặp searchValue của Exment)
 * vs Meilisearch (1 query). Đo min/avg/p95 + hệ số tăng tốc.
 */
class SearchBenchmarkCommand extends Command
{
    protected $signature = 'exment:search-benchmark
        {--rounds=20 : Số lần đo mỗi query}
        {--warmup=3 : Số lần chạy làm nóng (không tính)}
        {--queries= : Danh sách query, cách nhau bởi dấu phẩy}
        {--no-index : Bỏ qua bước reindex Meilisearch}';

    protected $description = 'So sánh hiệu năng global search: MySQL vs Meilisearch';

    private array $defaultQueries = ['invoice', 'report', 'customer', 'project', 'audit', 'meeting'];

    public function handle(): int
    {
        $client = MeiliClientFactory::make();
        try {
            $client->health();
        } catch (\Throwable $e) {
            $this->error('Không kết nối được Meilisearch: ' . $e->getMessage());
            return self::FAILURE;
        }

        $indexName = config('meilisearch.index');
        $indexer = new ExmentIndexer($client, new DocumentMapper(), $indexName, (int) config('meilisearch.batch_size'));
        $meili = new MeiliSearchService($client, $indexName);

        if (!$this->option('no-index')) {
            $this->info('Reindex Meilisearch (fresh)...');
            $result = $indexer->indexAll(true);
            $this->line('  -> ' . $result['total'] . ' documents.');
        }

        $tables = $indexer->searchableTables();
        $rounds = (int) $this->option('rounds');
        $warmup = (int) $this->option('warmup');
        $queries = $this->option('queries')
            ? array_map('trim', explode(',', $this->option('queries')))
            : $this->defaultQueries;

        $this->info(sprintf(
            'Benchmark %d query x %d rounds (warmup %d) trên %d bảng search-enabled.',
            count($queries),
            $rounds,
            $warmup,
            $tables->count()
        ));
        $this->newLine();

        $rows = [];
        $allMysql = [];
        $allMeili = [];

        foreach ($queries as $q) {
            // Đếm kết quả cả 2 đường để thấy rõ benchmark công bằng (cùng có kết quả).
            $mysqlHits = $this->countMysql($tables, $q);
            $meiliHits = count($meili->search($q, 10));

            $mysqlLat = $this->measure(fn () => $this->runMysql($tables, $q), $rounds, $warmup);
            $meiliLat = $this->measure(fn () => $meili->search($q, 10), $rounds, $warmup);

            $allMysql = array_merge($allMysql, $mysqlLat);
            $allMeili = array_merge($allMeili, $meiliLat);

            $ms = BenchmarkStats::summarize($mysqlLat);
            $me = BenchmarkStats::summarize($meiliLat);
            $speedup = $me['avg'] > 0 ? $ms['avg'] / $me['avg'] : 0;

            $rows[] = [
                $q,
                $mysqlHits,
                $meiliHits,
                sprintf('%.2f', $ms['avg']),
                sprintf('%.2f', $ms['p95']),
                sprintf('%.2f', $me['avg']),
                sprintf('%.2f', $me['p95']),
                sprintf('%.1fx', $speedup),
            ];
        }

        $this->table(
            ['query', 'MySQL hits', 'Meili hits', 'MySQL avg', 'MySQL p95', 'Meili avg', 'Meili p95', 'speedup'],
            $rows
        );

        $oms = BenchmarkStats::summarize($allMysql);
        $ome = BenchmarkStats::summarize($allMeili);
        $overall = $ome['avg'] > 0 ? $oms['avg'] / $ome['avg'] : 0;

        $this->newLine();
        $this->info('Tổng hợp (mọi query, đơn vị ms):');
        $this->line(sprintf('  MySQL     : avg %.2f | p95 %.2f', $oms['avg'], $oms['p95']));
        $this->line(sprintf('  Meilisearch: avg %.2f | p95 %.2f', $ome['avg'], $ome['p95']));
        $this->line(sprintf('  => Meilisearch nhanh hơn ~%.1f lần (theo avg).', $overall));

        return self::SUCCESS;
    }

    /**
     * Chạy warmup rồi đo $rounds lần, trả về mảng latency (ms).
     *
     * @return array<int,float>
     */
    private function measure(callable $fn, int $rounds, int $warmup): array
    {
        for ($i = 0; $i < $warmup; $i++) {
            $fn();
        }

        $latencies = [];
        for ($i = 0; $i < $rounds; $i++) {
            $start = microtime(true);
            $fn();
            $latencies[] = (microtime(true) - $start) * 1000;
        }

        return $latencies;
    }

    /**
     * Đường MySQL: lặp qua từng bảng search-enabled, gọi searchValue (giống header() gốc).
     */
    private function runMysql($tables, string $q): void
    {
        foreach ($tables as $table) {
            $table->searchValue($q, ['maxCount' => 10])->count();
        }
    }

    /**
     * Tổng số kết quả đường MySQL (để kiểm chứng benchmark công bằng).
     */
    private function countMysql($tables, string $q): int
    {
        $total = 0;
        foreach ($tables as $table) {
            $total += $table->searchValue($q, ['maxCount' => 10])->count();
        }
        return $total;
    }
}

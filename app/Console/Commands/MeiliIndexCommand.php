<?php

namespace App\Console\Commands;

use App\Services\Meili\DocumentMapper;
use App\Services\Meili\ExmentIndexer;
use App\Services\Meili\MeiliClientFactory;
use Illuminate\Console\Command;

class MeiliIndexCommand extends Command
{
    protected $signature = 'meili:index {--fresh : Xoá và tạo lại index trước khi index}';

    protected $description = 'Index dữ liệu Exment (custom table search-enabled) vào Meilisearch';

    public function handle(): int
    {
        $client = MeiliClientFactory::make();

        // Kiểm tra kết nối Meilisearch.
        try {
            $health = $client->health();
            if (($health['status'] ?? null) !== 'available') {
                $this->error('Meilisearch không sẵn sàng: ' . json_encode($health));
                return self::FAILURE;
            }
        } catch (\Throwable $e) {
            $this->error('Không kết nối được Meilisearch (' . config('meilisearch.host') . '): ' . $e->getMessage());
            return self::FAILURE;
        }

        $indexName = config('meilisearch.index');
        $indexer = new ExmentIndexer(
            $client,
            new DocumentMapper(),
            $indexName,
            (int) config('meilisearch.batch_size')
        );

        $tables = $indexer->searchableTables();
        if ($tables->isEmpty()) {
            $this->warn('Không có custom table nào search-enabled + có cột freeword để index.');
            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Index %d bảng vào "%s"%s...',
            $tables->count(),
            $indexName,
            $this->option('fresh') ? ' (fresh)' : ''
        ));

        $result = $indexer->indexAll((bool) $this->option('fresh'));

        foreach ($result['perTable'] as $name => $count) {
            $this->line(sprintf('  - %-30s %d records', $name, $count));
        }
        $this->info('Tổng cộng: ' . $result['total'] . ' documents đã index.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Services\Meili;

use Exceedone\Exment\Model\CustomTable;
use Illuminate\Support\Collection;
use Meilisearch\Client;

/**
 * Đẩy dữ liệu Exment (các custom table search-enabled) vào MỘT index gộp của Meilisearch.
 *
 * Tiêu chí index khớp với global search của Exment:
 *  - Bảng: CustomTable::searchEnabled() có >=1 cột freeword.
 *  - Cột: index_enabled && freeword_search (getFreewordSearchColumns()).
 */
class ExmentIndexer
{
    public function __construct(
        private Client $client,
        private DocumentMapper $mapper,
        private string $indexName,
        private int $batchSize
    ) {
    }

    /**
     * Danh sách custom table cần index (search-enabled + có cột freeword).
     *
     * @return Collection<int,CustomTable>
     */
    public function searchableTables(): Collection
    {
        return CustomTable::searchEnabled()->get()->filter(function (CustomTable $table) {
            return $table->getFreewordSearchColumns()->isNotEmpty();
        })->values();
    }

    /**
     * Index toàn bộ dữ liệu.
     *
     * @return array{total:int, perTable:array<string,int>}
     */
    public function indexAll(bool $fresh = false): array
    {
        $this->ensureIndex($fresh);
        $index = $this->client->index($this->indexName);

        $total = 0;
        $perTable = [];

        foreach ($this->searchableTables() as $table) {
            $columns = $table->getFreewordSearchColumns();
            $tableName = $table->table_name;
            $tableLabel = $table->table_view_name;
            $count = 0;

            getModelName($table)::query()->chunkById($this->batchSize, function ($records) use ($index, $columns, $tableName, $tableLabel, &$count) {
                $docs = [];
                foreach ($records as $record) {
                    $docs[] = $this->mapper->map($record, $columns, $tableName, $tableLabel);
                }

                if (!empty($docs)) {
                    $task = $index->addDocuments($docs, 'id');
                    $this->client->waitForTask($task['taskUid'], 60000);
                }

                $count += $records->count();
            });

            $perTable[$tableName] = $count;
            $total += $count;
        }

        return ['total' => $total, 'perTable' => $perTable];
    }

    /**
     * Đảm bảo index tồn tại và cấu hình đúng. Nếu $fresh: xoá rồi tạo lại.
     */
    private function ensureIndex(bool $fresh): void
    {
        if ($fresh) {
            try {
                $task = $this->client->deleteIndex($this->indexName);
                $this->client->waitForTask($task['taskUid'], 60000);
            } catch (\Throwable $e) {
                // Index chưa tồn tại -> bỏ qua.
            }
        }

        try {
            $task = $this->client->createIndex($this->indexName, ['primaryKey' => 'id']);
            $this->client->waitForTask($task['taskUid'], 60000);
        } catch (\Throwable $e) {
            // Index đã tồn tại -> bỏ qua.
        }

        $index = $this->client->index($this->indexName);
        $task = $index->updateFilterableAttributes(['table_name']);
        $this->client->waitForTask($task['taskUid'], 60000);
    }
}

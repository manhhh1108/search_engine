<?php

namespace App\Jobs;

use App\Services\Meili\DocumentMapper;
use App\Services\Meili\MeiliClientFactory;
use Exceedone\Exment\Model\CustomTable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Đồng bộ 1 document của Exment sang Meilisearch (chạy nền qua queue).
 * Chỉ truyền scalar (table_name, value_id, action) để serialize an toàn.
 */
class SyncMeiliDocumentJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;
    public int $backoff = 10;

    public function __construct(
        public string $tableName,
        public $valueId,
        public string $action // 'upsert' | 'delete'
    ) {
    }

    public function handle(): void
    {
        $client = MeiliClientFactory::make();
        $index = $client->index(config('meilisearch.index'));
        $mapper = new DocumentMapper();

        // Xoá document.
        if ($this->action === 'delete') {
            $index->deleteDocument($mapper->makeDocumentId($this->tableName, $this->valueId));
            return;
        }

        $table = CustomTable::getEloquent($this->tableName);
        if (!$table) {
            return;
        }

        // Upsert: nạp lại record. Nếu đã bị xoá -> xoá document.
        $record = getModelName($table)::find($this->valueId);
        if (!$record) {
            $index->deleteDocument($mapper->makeDocumentId($this->tableName, $this->valueId));
            return;
        }

        $doc = $mapper->map($record, $table->getFreewordSearchColumns(), $table->table_name, $table->table_view_name);
        $index->addDocuments([$doc], 'id');
    }
}

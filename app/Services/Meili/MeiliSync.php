<?php

namespace App\Services\Meili;

use App\Jobs\SyncMeiliDocumentJob;
use Exceedone\Exment\Model\CustomValue;

/**
 * Quyết định + dispatch job đồng bộ Meilisearch khi record Exment thay đổi.
 */
class MeiliSync
{
    /**
     * Xử lý 1 model vừa saved/deleted: nếu hợp lệ thì đẩy job sync.
     *
     * @param  mixed  $model
     * @param  string  $action  'upsert' | 'delete'
     */
    public static function handle($model, string $action): void
    {
        // Tắt qua config -> không làm gì.
        if (!boolval(config('meilisearch.realtime_sync'))) {
            return;
        }

        if (!self::shouldSync($model)) {
            return;
        }

        SyncMeiliDocumentJob::dispatch(
            $model->custom_table->table_name,
            $model->id,
            $action
        );
    }

    /**
     * Chỉ sync record của custom table search-enabled + có cột freeword.
     *
     * @param  mixed  $model
     */
    public static function shouldSync($model): bool
    {
        if (!($model instanceof CustomValue)) {
            return false;
        }

        $table = $model->custom_table;
        if (!$table || !boolval($table->getOption('search_enabled'))) {
            return false;
        }

        return $table->getFreewordSearchColumns()->isNotEmpty();
    }
}

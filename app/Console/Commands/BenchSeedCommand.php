<?php

namespace App\Console\Commands;

use Exceedone\Exment\Model\CustomColumn;
use Exceedone\Exment\Model\CustomTable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Seed dữ liệu giả vào bảng "information" để benchmark global search.
 * Mọi record đều có title bắt đầu bằng "[BENCH]" -> dễ dọn (--clean).
 */
class BenchSeedCommand extends Command
{
    protected $signature = 'bench:seed {count=3000 : Số record cần seed}
        {--clean : Xoá toàn bộ record benchmark đã seed}
        {--fast : Bulk insert thẳng vào DB (nhanh hơn nhiều, bỏ qua event Exment)}';

    protected $description = 'Seed/clean dữ liệu giả trong bảng information để benchmark';

    private const PREFIX = '[BENCH]';

    /** Từ vựng để ghép title -> query benchmark sẽ nhắm vào các từ này. */
    private array $vocab = [
        'invoice', 'report', 'contract', 'customer', 'product', 'shipment',
        'payment', 'budget', 'meeting', 'project', 'design', 'review',
        'release', 'incident', 'request', 'approval', 'inventory', 'forecast',
        'analysis', 'proposal', 'schedule', 'training', 'feedback', 'audit',
    ];

    public function handle(): int
    {
        $table = CustomTable::getEloquent('information');
        if (!$table) {
            $this->error('Không tìm thấy bảng "information".');
            return self::FAILURE;
        }

        $modelName = getModelName($table);

        if ($this->option('clean')) {
            $deleted = $modelName::where('value->title', 'like', '%' . self::PREFIX . '%')->delete();
            $this->info("Đã xoá {$deleted} record benchmark.");
            return self::SUCCESS;
        }

        $count = (int) $this->argument('count');

        if ($this->option('fast')) {
            return $this->seedFast($table, $modelName, $count);
        }

        $this->info("Seed {$count} record vào \"information\"...");
        $bar = $this->output->createProgressBar($count);
        $bar->start();

        for ($i = 1; $i <= $count; $i++) {
            // Từ khoá thật ở ĐẦU (Exment freeword = prefix match 'từ%'),
            // marker đẩy xuống cuối để vẫn dọn được bằng --clean.
            $title = $this->randomPhrase(3, 5) . ' ' . self::PREFIX;

            $model = $table->getValueModel();
            $model->setValue('title', $title);
            $model->setValue('body', '<p>' . $this->randomPhrase(15, 30) . '</p>');
            $model->setValue('view_flg', 1);
            $model->setValue('order', $i);
            $model->save();

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $total = $modelName::where('value->title', 'like', '%' . self::PREFIX . '%')->count();
        $this->info("Xong. Tổng record benchmark hiện có: {$total}.");
        $this->warn('Nhớ chạy "php artisan meili:index --fresh" (hoặc để benchmark tự index).');

        return self::SUCCESS;
    }

    /**
     * Bulk insert thẳng vào value table (nhanh, bỏ qua event Exment).
     * Tự điền cột value JSON + cột index của title để cả MySQL searchValue
     * lẫn Meilisearch (qua getValue) đều hoạt động.
     */
    private function seedFast(CustomTable $table, string $modelName, int $count): int
    {
        $tbl = getDBTableName($table);
        $titleCol = CustomColumn::getEloquent('title', $table)->getIndexColumnName();
        $now = now();

        $this->info("Bulk insert {$count} record vào \"{$tbl}\"...");
        $bar = $this->output->createProgressBar($count);
        $bar->start();

        $batchSize = 2000;
        $batch = [];
        for ($i = 1; $i <= $count; $i++) {
            $title = $this->randomPhrase(3, 5) . ' ' . self::PREFIX;
            $body = '<p>' . $this->randomPhrase(15, 30) . '</p>';

            $batch[] = [
                'suuid' => short_uuid(),
                'parent_type' => '',
                'parent_id' => null,
                'laravel_admin_escape' => '',
                'value' => json_encode([
                    'title' => $title,
                    'body' => $body,
                    'view_flg' => 1,
                    'order' => (string) $i,
                ], JSON_UNESCAPED_UNICODE),
                $titleCol => $title,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) >= $batchSize) {
                DB::table($tbl)->insert($batch);
                $batch = [];
                $bar->advance($batchSize);
            }
        }
        if (!empty($batch)) {
            DB::table($tbl)->insert($batch);
            $bar->advance(count($batch));
        }

        $bar->finish();
        $this->newLine(2);

        $total = $modelName::where('value->title', 'like', '%' . self::PREFIX . '%')->count();
        $this->info("Xong (fast). Tổng record benchmark hiện có: {$total}.");
        $this->warn('Nhớ chạy "php artisan meili:index --fresh" (hoặc để benchmark tự index).');

        return self::SUCCESS;
    }

    private function randomPhrase(int $min, int $max): string
    {
        $n = rand($min, $max);
        $words = [];
        for ($i = 0; $i < $n; $i++) {
            $words[] = $this->vocab[array_rand($this->vocab)];
        }
        return implode(' ', $words);
    }
}

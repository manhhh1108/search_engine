<?php

namespace App\Providers;

use App\Services\Meili\MeiliSync;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // [Meilisearch] Đồng bộ real-time: bắt mọi event saved/deleted của Eloquent,
        // MeiliSync tự lọc chỉ record CustomValue search-enabled rồi đẩy job.
        if (boolval(config('meilisearch.realtime_sync'))) {
            Event::listen('eloquent.saved: *', function ($eventName, $payload) {
                MeiliSync::handle($payload[0] ?? null, 'upsert');
            });
            Event::listen('eloquent.deleted: *', function ($eventName, $payload) {
                MeiliSync::handle($payload[0] ?? null, 'delete');
            });
        }
    }
}

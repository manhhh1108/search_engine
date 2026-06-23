<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Meilisearch connection
    |--------------------------------------------------------------------------
    | Dùng cho POC benchmark global search của Exment.
    */

    'host' => env('MEILISEARCH_HOST', 'http://127.0.0.1:7700'),

    'key' => env('MEILISEARCH_KEY', null),

    /*
    | Tên index gộp cho global search (1 index cho mọi custom table).
    */
    'index' => env('MEILISEARCH_INDEX', 'exment_global'),

    /*
    | Số document gửi lên Meilisearch mỗi batch khi index.
    */
    'batch_size' => (int) env('MEILISEARCH_BATCH_SIZE', 1000),

    /*
    | Toggle: bật để global search (header) của Exment chạy qua Meilisearch
    | thay vì vòng lặp MySQL. Tắt -> dùng lại logic gốc của Exment.
    | Dùng để A/B so sánh ngay trong cùng UI.
    */
    'global_search' => filter_var(env('MEILISEARCH_GLOBAL_SEARCH', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | Đồng bộ index real-time: record Exment thay đổi -> tự cập nhật Meilisearch
    | (qua event + queue job).
    */
    'realtime_sync' => filter_var(env('MEILISEARCH_REALTIME_SYNC', false), FILTER_VALIDATE_BOOLEAN),
];

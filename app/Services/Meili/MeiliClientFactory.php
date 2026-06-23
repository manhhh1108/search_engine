<?php

namespace App\Services\Meili;

use Meilisearch\Client;

/**
 * Tạo Meilisearch client từ config/meilisearch.php.
 */
class MeiliClientFactory
{
    public static function make(): Client
    {
        return new Client(
            config('meilisearch.host'),
            config('meilisearch.key')
        );
    }
}

<?php

namespace App\Services\Meili;

/**
 * Tính thống kê latency cho benchmark (logic thuần).
 */
class BenchmarkStats
{
    /**
     * @param  array<int,float>  $latencies  (ms)
     * @return array{count:int, min:float, avg:float, p95:float}
     */
    public static function summarize(array $latencies): array
    {
        $count = count($latencies);
        if ($count === 0) {
            return ['count' => 0, 'min' => 0.0, 'avg' => 0.0, 'p95' => 0.0];
        }

        $sorted = $latencies;
        sort($sorted);

        // p95 theo nearest-rank: rank = ceil(0.95 * n), lấy phần tử thứ rank (1-based).
        $rank = (int) ceil(0.95 * $count);
        $p95 = $sorted[$rank - 1];

        return [
            'count' => $count,
            'min' => (float) $sorted[0],
            'avg' => array_sum($sorted) / $count,
            'p95' => (float) $p95,
        ];
    }
}

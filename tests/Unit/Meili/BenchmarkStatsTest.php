<?php

namespace Tests\Unit\Meili;

use App\Services\Meili\BenchmarkStats;
use PHPUnit\Framework\TestCase;

class BenchmarkStatsTest extends TestCase
{
    public function test_summarize_single_value(): void
    {
        $this->assertSame(
            ['count' => 1, 'min' => 5.0, 'avg' => 5.0, 'p95' => 5.0],
            BenchmarkStats::summarize([5.0])
        );
    }

    public function test_summarize_basic_set(): void
    {
        // nearest-rank p95: ceil(0.95 * 5) = 5 -> phần tử thứ 5 = 50.
        $this->assertSame(
            ['count' => 5, 'min' => 10.0, 'avg' => 30.0, 'p95' => 50.0],
            BenchmarkStats::summarize([30.0, 10.0, 50.0, 20.0, 40.0])
        );
    }

    public function test_summarize_p95_of_1_to_100(): void
    {
        $values = range(1, 100);
        $summary = BenchmarkStats::summarize(array_map('floatval', $values));

        $this->assertSame(100, $summary['count']);
        $this->assertSame(1.0, $summary['min']);
        $this->assertSame(50.5, $summary['avg']);
        // ceil(0.95 * 100) = 95 -> phần tử thứ 95 = 95.
        $this->assertSame(95.0, $summary['p95']);
    }

    public function test_summarize_empty_returns_zeros(): void
    {
        $this->assertSame(
            ['count' => 0, 'min' => 0.0, 'avg' => 0.0, 'p95' => 0.0],
            BenchmarkStats::summarize([])
        );
    }
}

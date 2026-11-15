<?php

namespace Tests\Unit;

use App\Support\DataFreshness;
use PHPUnit\Framework\TestCase;

class DataFreshnessTest extends TestCase
{
    private const DAY = 86400;

    public function test_empty_table_is_missing(): void
    {
        $this->assertSame('missing', DataFreshness::evaluate(0, time(), 14));
        $this->assertSame('missing', DataFreshness::evaluate(0, null, 14));
    }

    public function test_old_data_is_stale(): void
    {
        $now = 1_800_000_000;
        $this->assertSame('stale', DataFreshness::evaluate(500, $now - 15 * self::DAY, 14, $now));
    }

    public function test_recent_data_is_fresh(): void
    {
        $now = 1_800_000_000;
        $this->assertSame('fresh', DataFreshness::evaluate(500, $now - 3 * self::DAY, 14, $now));
        $this->assertSame('fresh', DataFreshness::evaluate(500, $now - 14 * self::DAY, 14, $now));
    }

    public function test_unknown_age_with_rows_is_not_stale(): void
    {
        $this->assertSame('fresh', DataFreshness::evaluate(500, null, 14));
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Reporting;

use App\Reporting\MonthlyRevenue;
use PHPUnit\Framework\TestCase;

final class MonthlyRevenueTest extends TestCase
{
    public function testSeriesFillsMissingMonthsWithZero(): void
    {
        $series = MonthlyRevenue::series(
            new \DateTimeImmutable('2026-11-01'),
            3,
            ['2026-11' => 12000, '2027-01' => 5500],
            ['2026-12' => 3000],
        );

        self::assertSame(['2026-11', '2026-12', '2027-01'], array_map(static fn (MonthlyRevenue $m) => $m->month->format('Y-m'), $series));
        self::assertSame([12000, 0, 5500], array_map(static fn (MonthlyRevenue $m) => $m->invoiced->cents, $series));
        self::assertSame([0, 3000, 0], array_map(static fn (MonthlyRevenue $m) => $m->collected->cents, $series));
    }
}

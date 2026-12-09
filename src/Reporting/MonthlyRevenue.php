<?php

declare(strict_types=1);

namespace App\Reporting;

use App\Shared\Money;

final readonly class MonthlyRevenue
{
    public function __construct(
        public \DateTimeImmutable $month,
        public Money $invoiced,
        public Money $collected,
    ) {
    }

    /**
     * @param array<string, int> $invoicedByMonth  cents by month (Y-m)
     * @param array<string, int> $collectedByMonth cents by month (Y-m)
     *
     * @return list<self>
     */
    public static function series(\DateTimeImmutable $firstMonth, int $months, array $invoicedByMonth, array $collectedByMonth): array
    {
        $series = [];
        for ($i = 0; $i < $months; ++$i) {
            $month = $firstMonth->modify("+{$i} months");
            $key = $month->format('Y-m');
            $series[] = new self(
                $month,
                Money::fromCents($invoicedByMonth[$key] ?? 0),
                Money::fromCents($collectedByMonth[$key] ?? 0),
            );
        }

        return $series;
    }
}

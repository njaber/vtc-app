<?php

declare(strict_types=1);

namespace App\Reporting;

use App\Entity\Driver;
use App\Repository\DriverRepository;
use App\Repository\InvoiceRepository;
use App\Repository\PaymentRepository;
use App\Repository\RideRepository;
use App\Shared\Money;
use Psr\Clock\ClockInterface;

final readonly class Statistics
{
    public const int MONTHS = 12;

    public function __construct(
        private InvoiceRepository $invoices,
        private PaymentRepository $payments,
        private DriverRepository $drivers,
        private RideRepository $rides,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<MonthlyRevenue>
     */
    public function monthlyRevenue(): array
    {
        [$from, $to] = $this->period();

        return MonthlyRevenue::series(
            $from,
            self::MONTHS,
            $this->invoices->monthlyRevenueCents($from, $to),
            $this->payments->monthlyCollectedCents($from, $to),
        );
    }

    /**
     * @return list<array{driver: Driver, rides: int, revenue: Money, rating: ?float}>
     */
    public function driverPerformance(): array
    {
        [$from, $to] = $this->period();

        return array_map(static fn (array $row) => [
            'driver' => $row['driver'],
            'rides' => $row['rides'],
            'revenue' => Money::fromCents($row['revenueCents']),
            'rating' => $row['rating'],
        ], $this->drivers->performanceBetween($from, $to));
    }

    /**
     * @return array<string, int>
     */
    public function ridesByStatus(): array
    {
        return $this->rides->countByStatus();
    }

    /**
     * @return array{\DateTimeImmutable, \DateTimeImmutable}
     */
    private function period(): array
    {
        $nextMonth = $this->clock->now()->modify('first day of next month midnight');

        return [$nextMonth->modify(\sprintf('-%d months', self::MONTHS)), $nextMonth];
    }
}

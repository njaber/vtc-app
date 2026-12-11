<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Shared\Money;

final readonly class EarningsLine
{
    public function __construct(
        public string $reference,
        public \DateTimeImmutable $completedAt,
        public string $route,
        public Money $gross,
        public Money $net,
        public Money $commission,
        public Money $earnings,
        public Money $expenses,
    ) {
    }
}

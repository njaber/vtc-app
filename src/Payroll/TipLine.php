<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Shared\Money;

final readonly class TipLine
{
    public function __construct(
        public string $reference,
        public \DateTimeImmutable $paidAt,
        public Money $amount,
    ) {
    }
}

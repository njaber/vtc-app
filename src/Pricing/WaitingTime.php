<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Shared\Money;

final readonly class WaitingTime
{
    public function __construct(
        public int $minutes,
        public int $billedMinutes,
        public Money $charge,
    ) {
    }

    public function label(): string
    {
        $free = $this->minutes - $this->billedMinutes;

        return \sprintf('Attente %d min%s', $this->minutes, $free > 0 ? \sprintf(' (dont %d offerte%s)', $free, $free > 1 ? 's' : '') : '');
    }
}

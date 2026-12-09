<?php

declare(strict_types=1);

namespace App\Api\View;

use App\Shared\Money;

final readonly class MoneyView
{
    public string $currency;

    private function __construct(
        public int $cents,
        public string $formatted,
    ) {
        $this->currency = 'EUR';
    }

    public static function of(Money $money): self
    {
        return new self($money->cents, $money->format());
    }
}

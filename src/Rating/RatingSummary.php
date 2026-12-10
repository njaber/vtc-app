<?php

declare(strict_types=1);

namespace App\Rating;

final readonly class RatingSummary
{
    public function __construct(
        public float $average,
        public int $count,
    ) {
    }
}

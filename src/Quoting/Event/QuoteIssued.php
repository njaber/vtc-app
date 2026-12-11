<?php

declare(strict_types=1);

namespace App\Quoting\Event;

use App\Entity\Quote;

final readonly class QuoteIssued
{
    public function __construct(
        public Quote $quote,
    ) {
    }
}

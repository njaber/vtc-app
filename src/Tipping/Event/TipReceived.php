<?php

declare(strict_types=1);

namespace App\Tipping\Event;

use App\Entity\Tip;

final readonly class TipReceived
{
    public function __construct(
        public Tip $tip,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Rating\Event;

use App\Entity\Ride;

final readonly class RatingRequestDue
{
    public function __construct(
        public Ride $ride,
    ) {
    }
}

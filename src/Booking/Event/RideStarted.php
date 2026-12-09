<?php

declare(strict_types=1);

namespace App\Booking\Event;

use App\Entity\Ride;

final readonly class RideStarted
{
    public function __construct(
        public Ride $ride,
    ) {
    }
}

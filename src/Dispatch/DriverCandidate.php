<?php

declare(strict_types=1);

namespace App\Dispatch;

use App\Entity\Driver;
use App\Entity\Ride;

final readonly class DriverCandidate
{
    /**
     * @param list<Ride> $ridesThatDay
     */
    public function __construct(
        public Driver $driver,
        public array $ridesThatDay,
        public ?float $rating,
    ) {
    }
}

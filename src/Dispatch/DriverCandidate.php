<?php

declare(strict_types=1);

namespace App\Dispatch;

use App\Entity\Driver;
use App\Entity\DriverUnavailability;
use App\Entity\Ride;

final readonly class DriverCandidate
{
    /**
     * @param list<Ride>                 $ridesThatDay
     * @param list<DriverUnavailability> $unavailabilities
     */
    public function __construct(
        public Driver $driver,
        public array $ridesThatDay,
        public ?float $rating,
        public array $unavailabilities = [],
    ) {
    }
}

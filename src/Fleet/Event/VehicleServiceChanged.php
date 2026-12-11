<?php

declare(strict_types=1);

namespace App\Fleet\Event;

use App\Entity\Vehicle;

final readonly class VehicleServiceChanged
{
    public function __construct(
        public Vehicle $vehicle,
        public int $ridesToReassign = 0,
    ) {
    }
}

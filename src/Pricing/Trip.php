<?php

declare(strict_types=1);

namespace App\Pricing;

final readonly class Trip
{
    public function __construct(
        public float $distanceKm,
        public bool $toAirport = false,
    ) {
        if ($distanceKm <= 0) {
            throw new \InvalidArgumentException('La distance doit être positive.');
        }
    }
}

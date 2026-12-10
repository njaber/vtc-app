<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Entity\VehicleCategory;

final readonly class Trip
{
    public function __construct(
        public float $distanceKm,
        public bool $toAirport = false,
        public VehicleCategory $category = VehicleCategory::Standard,
        public ?\DateTimeImmutable $pickupAt = null,
    ) {
        if ($distanceKm <= 0) {
            throw new \InvalidArgumentException('La distance doit être positive.');
        }
    }
}

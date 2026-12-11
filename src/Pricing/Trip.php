<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Entity\VehicleCategory;

final readonly class Trip
{
    public const int MAX_STOPS = 3;

    public function __construct(
        public float $distanceKm,
        public bool $toAirport = false,
        public VehicleCategory $category = VehicleCategory::Standard,
        public ?\DateTimeImmutable $pickupAt = null,
        public int $stops = 0,
    ) {
        if ($distanceKm <= 0) {
            throw new \InvalidArgumentException('La distance doit être positive.');
        }
        if ($stops < 0 || $stops > self::MAX_STOPS) {
            throw new \InvalidArgumentException(\sprintf('Une course compte au plus %d arrêts intermédiaires.', self::MAX_STOPS));
        }
    }
}

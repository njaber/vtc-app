<?php

declare(strict_types=1);

namespace App\Tracking;

final readonly class DriverPosition
{
    public function __construct(
        public float $latitude,
        public float $longitude,
        public ?float $accuracyMeters,
        public \DateTimeImmutable $recordedAt,
    ) {
        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            throw new \InvalidArgumentException('Coordonnées hors limites.');
        }
    }
}

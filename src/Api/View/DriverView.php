<?php

declare(strict_types=1);

namespace App\Api\View;

use App\Entity\Driver;
use App\Entity\Vehicle;

final readonly class DriverView
{
    private function __construct(
        public string $name,
        public ?string $vehicle,
        public ?string $licensePlate,
        public string $phone,
    ) {
    }

    public static function of(Driver $driver, ?Vehicle $vehicle): self
    {
        return new self(
            $driver->getFullName(),
            $vehicle?->getModel(),
            $vehicle?->getLicensePlate(),
            (string) $driver->getPhone(),
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Api\View;

use App\Entity\Driver;

final readonly class DriverView
{
    private function __construct(
        public string $name,
        public string $vehicle,
        public string $licensePlate,
        public string $phone,
    ) {
    }

    public static function of(Driver $driver): self
    {
        return new self(
            $driver->getFullName(),
            (string) $driver->getVehicleModel(),
            (string) $driver->getLicensePlate(),
            (string) $driver->getPhone(),
        );
    }
}

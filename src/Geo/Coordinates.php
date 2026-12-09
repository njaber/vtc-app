<?php

declare(strict_types=1);

namespace App\Geo;

final readonly class Coordinates
{
    public function __construct(
        public float $longitude,
        public float $latitude,
    ) {
    }

    public function __toString(): string
    {
        return \sprintf('%.6F,%.6F', $this->longitude, $this->latitude);
    }
}

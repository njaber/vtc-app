<?php

declare(strict_types=1);

namespace App\Geo;

final readonly class Place
{
    public function __construct(
        public string $label,
        public Coordinates $coordinates,
        public bool $airport,
    ) {
    }
}

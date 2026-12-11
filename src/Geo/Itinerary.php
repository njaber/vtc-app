<?php

declare(strict_types=1);

namespace App\Geo;

final readonly class Itinerary
{
    /**
     * @param list<Place> $stops
     */
    public function __construct(
        public Place $from,
        public Place $to,
        public float $distanceKm,
        public int $durationMinutes,
        public array $stops = [],
    ) {
    }

    public function toAirport(): bool
    {
        return $this->from->airport || $this->to->airport;
    }
}

<?php

declare(strict_types=1);

namespace App\Geo;

interface RoutePlanner
{
    /**
     * @param list<string> $via
     */
    public function itinerary(string $from, string $to, array $via = []): ?Itinerary;
}

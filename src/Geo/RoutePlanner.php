<?php

declare(strict_types=1);

namespace App\Geo;

interface RoutePlanner
{
    public function itinerary(string $from, string $to): ?Itinerary;
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Geo\AddressSearch;
use App\Geo\Coordinates;
use App\Geo\Itinerary;
use App\Geo\Place;
use App\Geo\RoutePlanner;

final class FakeGeo implements AddressSearch, RoutePlanner
{
    public function suggest(string $query, int $limit = 5): array
    {
        return [
            new Place('Gare de Lyon, Paris', new Coordinates(2.373, 48.844), false),
            new Place('Aéroport de Paris-Orly', new Coordinates(2.389, 48.717), true),
        ];
    }

    public function itinerary(string $from, string $to): ?Itinerary
    {
        if (str_contains($from.$to, 'introuvable')) {
            return null;
        }

        return new Itinerary(
            new Place($from, new Coordinates(2.373, 48.844), false),
            new Place($to, new Coordinates(2.389, 48.717), str_contains($to, 'Orly')),
            20.7,
            33,
        );
    }
}

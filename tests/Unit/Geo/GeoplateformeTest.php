<?php

declare(strict_types=1);

namespace App\Tests\Unit\Geo;

use App\Geo\Geoplateforme;
use App\Geo\GeoUnavailable;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class GeoplateformeTest extends TestCase
{
    public function testSuggestReadsAddressesAndPointsOfInterest(): void
    {
        $geo = $this->geo(new JsonMockResponse(['features' => [
            self::address('Aeroport Paris Orly 94290 Villeneuve-le-Roi', 2.36, 48.72),
            self::poi(['Aéroport de Paris-Orly'], ['aérodrome', 'transport'], [], 2.37, 48.73),
            self::poi(['Gare de Lyon'], ['gare'], ['Paris'], 2.37, 48.84),
            self::address('Aeroport Paris Orly 94290 Villeneuve-le-Roi', 2.36, 48.72),
            ['properties' => ['label' => 'sans géométrie']],
        ]]));

        $places = $geo->suggest('  orly  ');

        self::assertSame(
            ['Aeroport Paris Orly 94290 Villeneuve-le-Roi', 'Aéroport de Paris-Orly', 'Gare de Lyon, Paris'],
            array_map(static fn ($p) => $p->label, $places),
        );
        self::assertSame([true, true, false], array_map(static fn ($p) => $p->airport, $places));
    }

    public function testShortQueriesAreNotSent(): void
    {
        self::assertSame([], $this->geo()->suggest('ab'));
    }

    public function testItineraryGeocodesBothAddressesThenRoutes(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requests) {
            $requests[] = $url;

            return match (true) {
                str_contains($url, 'q=Gare') => new JsonMockResponse(['features' => [self::address('Gare de Lyon 75012 Paris', 2.373, 48.844)]]),
                str_contains($url, 'q=A') => new JsonMockResponse(['features' => [self::poi(['Aéroport de Paris-Orly'], ['aérodrome'], [], 2.389, 48.717)]]),
                default => new JsonMockResponse(['distance' => 20.6576, 'duration' => 32.5]),
            };
        }, 'https://data.geopf.fr');
        $geo = new Geoplateforme($client, new ArrayAdapter(), new NullLogger());

        $itinerary = $geo->itinerary('Gare de Lyon, Paris', 'Aéroport Orly');
        $geo->itinerary('Gare de Lyon, Paris', 'Aéroport Orly');

        self::assertNotNull($itinerary);
        self::assertSame(20.7, $itinerary->distanceKm);
        self::assertSame(33, $itinerary->durationMinutes);
        self::assertTrue($itinerary->toAirport());
        self::assertCount(3, $requests, 'Le second appel doit venir du cache.');
        self::assertStringContainsString('start=2.373000%2C48.844000', $requests[2]);
    }

    public function testItineraryPassesThroughStops(): void
    {
        $requests = [];
        $client = new MockHttpClient(static function (string $method, string $url) use (&$requests) {
            $requests[] = $url;

            return match (true) {
                str_contains($url, 'q=Bastille') => new JsonMockResponse(['features' => [self::address('Place de la Bastille 75011 Paris', 2.369, 48.853)]]),
                str_contains($url, 'q=Gare') => new JsonMockResponse(['features' => [self::address('Gare de Lyon 75012 Paris', 2.373, 48.844)]]),
                str_contains($url, 'q=Montreuil') => new JsonMockResponse(['features' => [self::address('Montreuil', 2.44, 48.86)]]),
                default => new JsonMockResponse(['distance' => 9.04, 'duration' => 21.2]),
            };
        }, 'https://data.geopf.fr');

        $itinerary = new Geoplateforme($client, new ArrayAdapter(), new NullLogger())->itinerary('Gare de Lyon', 'Montreuil', ['Bastille']);

        self::assertNotNull($itinerary);
        self::assertSame(['Place de la Bastille 75011 Paris'], array_map(static fn ($p) => $p->label, $itinerary->stops));
        self::assertSame(9.0, $itinerary->distanceKm);
        self::assertStringContainsString('intermediates=2.369000%2C48.853000', (string) end($requests));
    }

    public function testUnknownAddressGivesNoItinerary(): void
    {
        self::assertNull($this->geo(new JsonMockResponse(['features' => []]), new JsonMockResponse(['features' => []]))->itinerary('zzz', 'yyy'));
    }

    public function testServerErrorIsReported(): void
    {
        $this->expectException(GeoUnavailable::class);

        $this->geo(new MockResponse('', ['http_code' => 503]))->suggest('Gare de Lyon');
    }

    private function geo(MockResponse ...$responses): Geoplateforme
    {
        return new Geoplateforme(new MockHttpClient($responses, 'https://data.geopf.fr'), new ArrayAdapter(), new NullLogger());
    }

    /**
     * @return array<string, mixed>
     */
    private static function address(string $label, float $lon, float $lat): array
    {
        return ['geometry' => ['coordinates' => [$lon, $lat]], 'properties' => ['_type' => 'address', 'label' => $label]];
    }

    /**
     * @param list<string> $names
     * @param list<string> $categories
     * @param list<string> $cities
     *
     * @return array<string, mixed>
     */
    private static function poi(array $names, array $categories, array $cities, float $lon, float $lat): array
    {
        return ['geometry' => ['coordinates' => [$lon, $lat]], 'properties' => ['_type' => 'poi', 'name' => $names, 'category' => $categories, 'city' => $cities]];
    }
}

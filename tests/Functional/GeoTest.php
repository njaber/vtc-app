<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Ride;
use App\Entity\User;
use App\Geo\Geoplateforme;
use App\Security\ApiTokenIssuer;

final class GeoTest extends AppWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->client->disableReboot();
        static::getContainer()->set(Geoplateforme::class, new FakeGeo());
    }

    public function testAddressSuggestions(): void
    {
        $this->client->request('GET', '/api/adresses?q=orly');

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '[{"label":"Gare de Lyon, Paris","airport":false},{"label":"Aéroport de Paris-Orly","airport":true}]',
            (string) $this->client->getResponse()->getContent(),
        );
    }

    public function testItinerary(): void
    {
        $this->client->request('GET', '/api/itineraire?depart=Gare+de+Lyon&arrivee=A%C3%A9roport+Orly');

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '{"from":"Gare de Lyon","to":"Aéroport Orly","distanceKm":20.7,"durationMinutes":33,"toAirport":true,"stops":[]}',
            (string) $this->client->getResponse()->getContent(),
        );
    }

    public function testItineraryThroughStops(): void
    {
        $this->client->request('GET', '/api/itineraire?depart=Gare+de+Lyon&arrivee=Montreuil&etapes[]=Bastille&etapes[]=+&etapes[]=Nation');

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '{"from":"Gare de Lyon","to":"Montreuil","distanceKm":28.7,"durationMinutes":53,"toAirport":false,"stops":["Bastille","Nation"]}',
            (string) $this->client->getResponse()->getContent(),
        );
    }

    public function testItineraryRejectsTooManyStops(): void
    {
        $this->client->request('GET', '/api/itineraire?depart=A&arrivee=B&etapes[]=1&etapes[]=2&etapes[]=3&etapes[]=4');

        self::assertResponseStatusCodeSame(400);
    }

    public function testItineraryNotFound(): void
    {
        $this->client->request('GET', '/api/itineraire?depart=introuvable&arrivee=Orly');

        self::assertResponseStatusCodeSame(404);
    }

    public function testApiBookingComputesTheDistance(): void
    {
        $user = User::forCustomer($this->createCustomer());
        $user->markEmailAsVerified(new \DateTimeImmutable());
        $user->setPassword('!');
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();
        $token = static::getContainer()->get(ApiTokenIssuer::class)->issue($user, 'test');

        $this->client->jsonRequest('POST', '/api/v1/courses', [
            'pickupAddress' => 'Gare de Lyon, Paris',
            'dropoffAddress' => 'Aéroport Orly',
            'pickupAt' => new \DateTimeImmutable('+2 days')->format(\DATE_ATOM),
        ], ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);

        self::assertResponseStatusCodeSame(201);
        $ride = $this->findOne(Ride::class);
        self::assertSame(20.7, $ride->getDistanceKm());
        self::assertTrue($ride->isToAirport());
        self::assertSame(5500, $ride->getPrice()->cents);
    }
}

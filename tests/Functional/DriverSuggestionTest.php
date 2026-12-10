<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Entity\VehicleCategory;

final class DriverSuggestionTest extends AppWebTestCase
{
    public function testAdminAssignsTheSuggestedDriverInOneClick(): void
    {
        $free = $this->createDriver('AA-111-AA');
        $loaded = $this->createDriver('BB-222-BB');
        $this->createDriver('VV-333-VV', category: VehicleCategory::Van);
        $earlier = $this->bookRide($this->createCustomer('matin@example.com'), 'tomorrow 08:00');
        $this->workflow()->assign($earlier, $loaded);
        $ride = $this->bookRide($this->createCustomer(), 'tomorrow 15:00');

        $this->logIn();
        $crawler = $this->client->request('GET', '/admin/courses/'.$ride->getId());
        $suggested = $crawler->filter('.suggestions li');
        self::assertCount(2, $suggested);
        self::assertStringContainsString('Aucune autre course ce jour-là', $suggested->eq(0)->text());
        self::assertStringContainsString('1 autre course ce jour-là', $suggested->eq(1)->text());

        $this->client->submit($suggested->eq(0)->selectButton('Choisir')->form());
        self::assertResponseRedirects('/admin/courses/'.$ride->getId(), 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'affectée à');

        $ride = $this->findOne(Ride::class, ['id' => $ride->getId()]);
        self::assertSame(RideStatus::Assigned, $ride->getStatus());
        self::assertSame($free->getId(), $ride->getDriver()?->getId());
    }

    public function testPlanningOffersTheBestDriverForUnassignedRides(): void
    {
        $driver = $this->createDriver();
        $ride = $this->bookRide($this->createCustomer(), 'tomorrow 10:00');

        $this->logIn();
        $this->client->request('GET', '/admin/planning?semaine='.new \DateTimeImmutable('tomorrow')->format('o-\WW'));
        self::assertSelectorTextContains('.slot__suggest button', '→ Nicolas R.');

        $this->client->submitForm('→ Nicolas R.');
        self::assertResponseRedirects(null, 303);
        self::assertStringStartsWith('/admin/planning', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame($driver->getId(), $this->findOne(Ride::class, ['id' => $ride->getId()])->getDriver()?->getId());
    }
}

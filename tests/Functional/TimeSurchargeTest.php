<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Invoice;
use App\Entity\Ride;
use App\Pricing\TimeSurcharge;
use App\Pricing\TimeSurcharges;

final class TimeSurchargeTest extends AppWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        static::getContainer()->set(TimeSurcharges::class, new TimeSurcharges(night: 20, holiday: 15, peak: 10));
    }

    public function testEstimateShowsTheSurcharge(): void
    {
        $nextSunday = new \DateTimeImmutable('next sunday 15:00');
        $this->client->request('GET', '/api/estimation?distanceKm=12&pickupAt='.urlencode($nextSunday->format('Y-m-d\TH:i')));

        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame(3059, $data['priceInCents']);
        self::assertSame(['kind' => 'holiday', 'percent' => 15, 'label' => 'Majoration dimanche et jours fériés (+15 %)'], $data['surcharge']);

        $this->client->request('GET', '/api/estimation?distanceKm=12&pickupAt=pas-une-date');
        self::assertResponseStatusCodeSame(400);
    }

    public function testSurchargeIsFrozenOnTheRideAndShownOnTheInvoice(): void
    {
        $ride = $this->bookRide($this->createCustomer(), 'tomorrow 23:30');

        self::assertSame(3192, $ride->getPrice()->cents);
        self::assertSame(TimeSurcharge::Night, $ride->getTimeSurcharge()?->kind);
        self::assertSame(20, $ride->getTimeSurcharge()->percent);

        $this->logIn();
        $this->client->request('GET', '/admin/courses/'.$ride->getId());
        self::assertSelectorTextContains('main', 'Majoration de nuit (+20 %)');

        $ride = $this->findOne(Ride::class, ['id' => $ride->getId()]);
        $this->workflow()->assign($ride, $this->createDriver());
        $this->workflow()->start($ride);
        $this->workflow()->complete($ride);
        self::assertStringContainsString('majoration de nuit (+20 %)', $this->findOne(Invoice::class)->getDescription());
    }

    public function testAirportFlatRateIsNotSurcharged(): void
    {
        $ride = $this->bookRide($this->createCustomer(), 'tomorrow 23:30', 30, toAirport: true);

        self::assertSame(5500, $ride->getPrice()->cents);
        self::assertNull($ride->getTimeSurcharge());
    }
}

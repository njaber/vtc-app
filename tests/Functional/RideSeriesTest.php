<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Booking\RecurringRides;
use App\Booking\RideSeriesRequest;
use App\Entity\Customer;
use App\Entity\Ride;
use App\Entity\RideSeries;
use App\Entity\RideSeriesStatus;
use App\Entity\RideStatus;
use App\Entity\User;

final class RideSeriesTest extends AppWebTestCase
{
    public function testCustomerCreatesARecurringRideAndRidesAreBookedAhead(): void
    {
        $customer = $this->createCustomer();
        $user = User::forCustomer($customer);
        $user->markEmailAsVerified(new \DateTimeImmutable());
        $this->logIn($user);

        $this->client->request('GET', '/mon-compte/trajets-reguliers/nouveau');
        $this->client->submitForm('Enregistrer le trajet', [
            'ride_series[pickupAddress]' => 'Gare de Lyon, Paris',
            'ride_series[dropoffAddress]' => 'La Défense, Puteaux',
            'ride_series[distanceKm]' => '11.5',
            'ride_series[weekdays]' => ['1', '2', '3', '4', '5', '6', '7'],
            'ride_series[time]' => '08:00',
            'ride_series[startsOn]' => new \DateTimeImmutable('tomorrow')->format('Y-m-d'),
        ]);
        self::assertResponseRedirects('/mon-compte/trajets-reguliers', 303);
        self::assertEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Trajet régulier enregistré');
        self::assertSelectorTextContains('table', 'La Défense');

        $rides = $this->entityManager()->getRepository(Ride::class)->findBy([], ['pickupAt' => 'ASC']);
        self::assertCount(RecurringRides::HORIZON_DAYS, $rides);
        self::assertSame(new \DateTimeImmutable('tomorrow 08:00')->format('Y-m-d H:i'), $rides[0]->getPickupAt()->format('Y-m-d H:i'));
        self::assertNotNull($rides[0]->getSeries());

        self::assertSame(0, static::getContainer()->get(RecurringRides::class)->generateDue());
    }

    public function testSuspendCancelsUpcomingRidesAndResumeBooksAgain(): void
    {
        $customer = $this->createCustomer();
        $series = $this->createSeries($customer);
        self::assertSame(RecurringRides::HORIZON_DAYS, $this->entityManager()->getRepository(Ride::class)->count(['status' => RideStatus::Booked]));

        $this->logIn(User::forCustomer($customer));
        $this->client->request('GET', '/mon-compte/trajets-reguliers');
        $this->client->submitForm('Suspendre');
        self::assertResponseRedirects(null, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', RecurringRides::HORIZON_DAYS.' course(s) à venir annulée(s)');
        self::assertSame(0, $this->entityManager()->getRepository(Ride::class)->count(['status' => RideStatus::Booked]));

        $this->client->submitForm('Reprendre');
        $this->client->followRedirect();
        self::assertSame(RideSeriesStatus::Active, $this->findOne(RideSeries::class, ['id' => $series->getId()])->getStatus());
        self::assertSame(RecurringRides::HORIZON_DAYS, $this->entityManager()->getRepository(Ride::class)->count(['status' => RideStatus::Booked]));
    }

    public function testOtherCustomersCannotTouchTheSeries(): void
    {
        $series = $this->createSeries($this->createCustomer());
        $this->logIn(User::forCustomer($this->createCustomer('autre@example.com')));

        $this->client->request('GET', '/mon-compte/trajets-reguliers');
        self::assertSelectorTextContains('main', 'Aucun trajet régulier');
        $this->client->request('POST', '/mon-compte/trajets-reguliers/'.$series->getId().'/terminer', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAdminEndsASeries(): void
    {
        $series = $this->createSeries($this->createCustomer());
        $this->logIn();

        $this->client->request('GET', '/admin/trajets-reguliers');
        self::assertSelectorTextContains('table', 'Claire Martin');
        $this->client->submitForm('Terminer');
        $this->client->followRedirect();

        self::assertSame(RideSeriesStatus::Ended, $this->findOne(RideSeries::class, ['id' => $series->getId()])->getStatus());
        self::assertSame(0, static::getContainer()->get(RecurringRides::class)->generateDue());
    }

    private function createSeries(Customer $customer): RideSeries
    {
        $request = new RideSeriesRequest();
        $request->pickupAddress = 'Gare de Lyon, Paris';
        $request->dropoffAddress = 'La Défense, Puteaux';
        $request->distanceKm = 11.5;
        $request->weekdays = [1, 2, 3, 4, 5, 6, 7];
        $request->time = new \DateTimeImmutable('08:00');
        $request->startsOn = new \DateTimeImmutable('tomorrow');

        return static::getContainer()->get(RecurringRides::class)->create($customer, $request);
    }
}

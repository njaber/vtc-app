<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Invoice;
use App\Entity\Ride;
use App\Entity\User;

final class StopsAndWaitingTest extends AppWebTestCase
{
    public function testBookingWithStopsIsPricedPerStop(): void
    {
        $this->logIn();
        $customer = $this->createCustomer();

        $this->postBooking($customer->getId(), [0 => 'Place de la Bastille, Paris', 3 => '  ', 5 => 'Place de la Nation, Paris']);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', '42,60');
        self::assertSelectorTextContains('.details', '2. Place de la Nation, Paris');
        self::assertSame(['Place de la Bastille, Paris', 'Place de la Nation, Paris'], $this->findOne(Ride::class)->getStops());
    }

    public function testTooManyStopsAreRefused(): void
    {
        $this->logIn();
        $customer = $this->createCustomer();

        $this->postBooking($customer->getId(), ['B', 'C', 'D', 'E']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.stops', 'Trois arrêts intermédiaires au plus.');
    }

    public function testPriceEstimateCountsStops(): void
    {
        $this->client->request('GET', '/api/estimation?distanceKm=12&stops=2');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"priceInCents":4260', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/api/estimation?distanceKm=12&stops=4');
        self::assertResponseStatusCodeSame(400);
    }

    public function testDriverRecordsWaitingTimeWhenCompleting(): void
    {
        $driver = $this->createDriver();
        $ride = $this->bookRide($this->createCustomer());
        $this->workflow()->assign($ride, $driver);
        $this->workflow()->start($ride);
        $this->logIn(User::forDriver($driver));

        $this->client->request('GET', '/chauffeur/courses/'.$ride->getId());
        $this->client->submitForm('Terminer la course', ['waiting_minutes' => '17']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.details', 'Attente 17 min (dont 5 offertes) : 6,00');
        $invoice = $this->findOne(Invoice::class);
        self::assertSame(3260, $invoice->getTotalIncludingTax()->cents);
        self::assertSame([2660, 600], array_map(static fn (array $line) => $line['amount']->cents, $invoice->getLines()));
    }

    public function testUnreasonableWaitingTimeIsRefused(): void
    {
        $ride = $this->bookRide($this->createCustomer());
        $this->workflow()->assign($ride, $this->createDriver());
        $this->workflow()->start($ride);
        $this->logIn();

        $this->client->request('GET', '/admin/courses/'.$ride->getId());
        $this->client->submitForm('Terminer et facturer', ['waiting_minutes' => '500']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'entre 0 et 240 minutes');
        self::assertSame(0, $this->entityManager()->getRepository(Invoice::class)->count());
    }

    /**
     * @param array<int, string> $stops
     */
    private function postBooking(?int $customerId, array $stops): void
    {
        $this->client->request('POST', '/admin/courses/nouvelle', ['ride_booking' => [
            'customer' => (string) $customerId,
            'pickupAddress' => 'Gare de Lyon, Paris',
            'stops' => $stops,
            'dropoffAddress' => 'Montreuil',
            'pickupAt' => new \DateTimeImmutable('+1 day')->format('Y-m-d\TH:i'),
            'distanceKm' => '12',
            'vehicleCategory' => 'standard',
            'passengers' => '1',
            '_token' => 'csrf-token',
        ]], server: ['HTTP_ORIGIN' => 'http://localhost']);
    }
}

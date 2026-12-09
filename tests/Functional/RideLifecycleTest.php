<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Invoice;
use App\Entity\Ride;
use App\Entity\RideStatus;

final class RideLifecycleTest extends AppWebTestCase
{
    public function testBookAssignStartCompleteIssuesInvoice(): void
    {
        $this->logIn();
        $customer = $this->createCustomer();
        $driver = $this->createDriver();

        $this->client->request('GET', '/admin/courses/nouvelle?client='.$customer->getId());
        $this->client->submitForm('Réserver', [
            'ride_booking[pickupAddress]' => 'Gare de Lyon, Paris',
            'ride_booking[dropoffAddress]' => 'Montreuil',
            'ride_booking[pickupAt]' => (new \DateTimeImmutable('+1 day'))->format('Y-m-d\TH:i'),
            'ride_booking[distanceKm]' => '12',
        ]);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', '26,60');

        $ride = $this->entityManager()->getRepository(Ride::class)->findOneBy([]);
        self::assertSame(RideStatus::Booked, $ride->getStatus());

        $this->client->submitForm('Affecter', ['assign_driver[driver]' => (string) $driver->getId()]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Nicolas Robert');

        $this->client->submitForm('Démarrer');
        $this->client->followRedirect();
        $this->client->submitForm('Terminer et facturer');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.badge', 'Terminée');
        $invoice = $this->entityManager()->getRepository(Invoice::class)->findOneBy([]);
        self::assertNotNull($invoice);
        self::assertMatchesRegularExpression('/^F-\d{4}-00001$/', $invoice->getNumber());
        self::assertSame(2660, $invoice->getTotalIncludingTax()->cents);

        $this->client->clickLink('Facture '.$invoice->getNumber());
        self::assertSelectorTextContains('.invoice__grand + dd', '26,60');
    }

    public function testInvalidBookingIsRejected(): void
    {
        $this->logIn();
        $this->createCustomer();

        $this->client->request('GET', '/admin/courses/nouvelle');
        $this->client->submitForm('Réserver', [
            'ride_booking[pickupAddress]' => '',
            'ride_booking[dropoffAddress]' => 'Montreuil',
            'ride_booking[pickupAt]' => '2020-01-01T10:00',
            'ride_booking[distanceKm]' => '-4',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager()->getRepository(Ride::class)->count());
    }

    public function testDriverCannotTakeTwoOverlappingRides(): void
    {
        $this->logIn();
        $customer = $this->createCustomer();
        $driver = $this->createDriver();
        $pickupAt = (new \DateTimeImmutable('+1 day'))->format('Y-m-d\T10:00');

        foreach (['10:00', '10:30'] as $time) {
            $this->client->request('GET', '/admin/courses/nouvelle?client='.$customer->getId());
            $this->client->submitForm('Réserver', [
                'ride_booking[pickupAddress]' => 'Paris',
                'ride_booking[dropoffAddress]' => 'Orly',
                'ride_booking[pickupAt]' => str_replace('10:00', $time, $pickupAt),
                'ride_booking[distanceKm]' => '18',
            ]);
            $this->client->followRedirect();
            $this->client->submitForm('Affecter', ['assign_driver[driver]' => (string) $driver->getId()]);
            $this->client->followRedirect();
        }

        self::assertSelectorTextContains('.flash--error', 'horaire proche');
    }
}

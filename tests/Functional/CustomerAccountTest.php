<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Customer;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Entity\User;

final class CustomerAccountTest extends AppWebTestCase
{
    public function testRegisterThenBookOnline(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', [
            'registration[firstName]' => 'Julie',
            'registration[lastName]' => 'Lefèvre',
            'registration[email]' => 'Julie@Example.com',
            'registration[phone]' => '07 56 78 90 12',
            'registration[plainPassword][first]' => 'motdepasse',
            'registration[plainPassword][second]' => 'motdepasse',
        ]);

        self::assertResponseRedirects('/mon-compte/reserver');
        $this->client->followRedirect();

        $this->client->submitForm('Réserver', [
            'ride_booking[pickupAddress]' => '10 rue du Commerce, Melun',
            'ride_booking[dropoffAddress]' => 'Aéroport Paris-Orly',
            'ride_booking[pickupAt]' => (new \DateTimeImmutable('+2 days'))->format('Y-m-d\TH:i'),
            'ride_booking[distanceKm]' => '45',
            'ride_booking[toAirport]' => '1',
        ]);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'to', 'julie@example.com');
        self::assertEmailHtmlBodyContains($email, '55,00');

        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Course C-');

        $customer = $this->entityManager()->getRepository(Customer::class)->findOneBy(['email' => 'julie@example.com']);
        $ride = $this->entityManager()->getRepository(Ride::class)->findOneBy([]);
        self::assertSame($customer->getId(), $ride->getCustomer()->getId());
        self::assertSame(5500, $ride->getPrice()->cents);
    }

    public function testRegistrationRefusesExistingCustomerFile(): void
    {
        $this->createCustomer('claire@example.com');

        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', [
            'registration[firstName]' => 'Claire',
            'registration[lastName]' => 'Martin',
            'registration[email]' => 'claire@example.com',
            'registration[phone]' => '06 12 34 56 78',
            'registration[plainPassword][first]' => 'motdepasse',
            'registration[plainPassword][second]' => 'motdepasse',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Un dossier client existe déjà');
        self::assertSame(0, $this->entityManager()->getRepository(User::class)->count());
    }

    public function testCustomerCancelsOwnRide(): void
    {
        $customer = $this->createCustomer();
        $ride = $this->bookRide($customer);
        $this->logIn(User::forCustomer($customer));

        $this->client->request('GET', '/mon-compte/courses/'.$ride->getId());
        $this->client->submitForm('Annuler la course');

        self::assertEmailCount(1);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Course annulée');
        self::assertSame(RideStatus::Cancelled, $this->entityManager()->getRepository(Ride::class)->find($ride->getId())->getStatus());
    }

    public function testCancelButtonHiddenOneHourBeforePickup(): void
    {
        $customer = $this->createCustomer();
        $ride = $this->bookRide($customer, '+30 minutes');
        $this->logIn(User::forCustomer($customer));

        $this->client->request('GET', '/mon-compte/courses/'.$ride->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[action$="/annuler"]');
    }

    public function testCustomerCannotSeeAnotherCustomersRide(): void
    {
        $ride = $this->bookRide($this->createCustomer('claire@example.com'));
        $this->logIn(User::forCustomer($this->createCustomer('other@example.com')));

        $this->client->request('GET', '/mon-compte/courses/'.$ride->getId());

        self::assertResponseStatusCodeSame(403);
    }
}

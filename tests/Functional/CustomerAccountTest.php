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

        self::assertResponseRedirects('/mon-compte');
        self::assertEmailCount(1);
        $verification = self::getMailerMessage();
        self::assertEmailHeaderSame($verification, 'subject', 'Confirmez votre adresse e-mail');
        $this->client->followRedirect();
        self::assertSelectorExists('.notice');

        $this->client->request('GET', '/mon-compte/reserver');
        self::assertResponseRedirects('/mon-compte');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Confirmez d\'abord');

        $this->client->request('GET', $this->linkFrom($verification));
        self::assertResponseRedirects('/mon-compte');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Adresse e-mail confirmée');

        $this->client->request('GET', '/mon-compte/reserver');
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

    public function testVerificationLinkWorksOnlyOnce(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('Créer mon compte', [
            'registration[firstName]' => 'Julie',
            'registration[lastName]' => 'Lefèvre',
            'registration[email]' => 'julie@example.com',
            'registration[phone]' => '07 56 78 90 12',
            'registration[plainPassword][first]' => 'motdepasse',
            'registration[plainPassword][second]' => 'motdepasse',
        ]);
        $link = $this->linkFrom(self::getMailerMessage());

        $this->client->request('GET', $link);
        $this->client->request('GET', str_replace('hash=', 'hash=x', $link));
        $this->client->followRedirect();

        self::assertSelectorNotExists('.flash--error');
        self::assertTrue($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'julie@example.com'])->isEmailVerified());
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

    private function linkFrom(\Symfony\Component\Mime\RawMessage $email): string
    {
        \assert($email instanceof \Symfony\Component\Mime\Email);
        preg_match('#href="(http[^"]+)"#', (string) $email->getHtmlBody(), $matches);

        return html_entity_decode($matches[1]);
    }
}

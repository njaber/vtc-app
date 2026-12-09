<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Invoice;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Entity\User;

final class DriverAreaTest extends AppWebTestCase
{
    public function testDriverStartsAndCompletesOwnRide(): void
    {
        $driver = $this->createDriver();
        $ride = $this->bookRide($this->createCustomer());
        $this->workflow()->assign($ride, $driver);
        $this->logIn(User::forDriver($driver));

        $this->client->request('GET', '/chauffeur');
        self::assertSelectorTextContains('table', $ride->getReference());

        $this->client->clickLink($ride->getReference());
        $this->client->submitForm('Démarrer la course');
        $this->client->followRedirect();
        $this->client->submitForm('Terminer la course');

        self::assertEmailCount(1);
        $invoiceEmail = self::getMailerMessage();
        self::assertEmailHeaderSame($invoiceEmail, 'subject', 'Votre facture F-'.date('Y').'-00001');
        self::assertEmailAttachmentCount($invoiceEmail, 1);

        $this->client->followRedirect();
        self::assertSelectorTextContains('.badge', 'Terminée');
        self::assertSame(RideStatus::Completed, $this->entityManager()->getRepository(Ride::class)->find($ride->getId())->getStatus());
        self::assertSame(1, $this->entityManager()->getRepository(Invoice::class)->count());
    }

    public function testDriverCannotOpenSomeoneElsesRide(): void
    {
        $mine = $this->createDriver('AB-123-CD');
        $other = $this->createDriver('ZZ-999-ZZ');
        $ride = $this->bookRide($this->createCustomer());
        $this->workflow()->assign($ride, $other);
        $this->logIn(User::forDriver($mine));

        $this->client->request('GET', '/chauffeur/courses/'.$ride->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testDriverCannotReachBackOffice(): void
    {
        $this->logIn(User::forDriver($this->createDriver()));

        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }
}

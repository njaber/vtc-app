<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Driver;
use App\Entity\Invoice;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Entity\User;
use App\Payroll\DriverStatements;
use Symfony\Component\Mime\Email;

final class CancellationFeesTest extends AppWebTestCase
{
    public function testLateCustomerCancellationIsInvoiced(): void
    {
        $customer = $this->createCustomer();
        $ride = $this->bookRide($customer, '+3 hours');
        $this->logIn(User::forCustomer($customer));

        $this->client->request('GET', '/mon-compte/courses/'.$ride->getId());
        self::assertSelectorTextContains('.notice', 'frais de 13,30');
        $this->client->submitForm('Annuler la course');

        self::assertEmailCount(2);
        $cancellation = array_values(array_filter(self::getMailerMessages(), static fn ($email) => $email instanceof Email && str_ends_with((string) $email->getSubject(), 'annulée')));
        self::assertCount(1, $cancellation);
        self::assertEmailHtmlBodyContains($cancellation[0], 'tardive de <strong>13,30');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Des frais d\'annulation tardive de 13,30 € vous sont facturés.');
        self::assertSelectorTextContains('.details', 'Frais d\'annulation tardive');

        $invoice = $this->findOne(Invoice::class);
        self::assertSame(1330, $invoice->getTotalIncludingTax()->cents);
        self::assertStringStartsWith('Frais d\'annulation tardive : course '.$ride->getReference(), $invoice->getLines()[0]['description']);
    }

    public function testAdminChoosesWhetherToChargeTheLateFee(): void
    {
        $customer = $this->createCustomer();
        $free = $this->bookRide($customer, '+3 hours');
        $charged = $this->bookRide($customer, '+4 hours');
        $this->logIn();

        $this->client->request('GET', '/admin/courses/'.$free->getId());
        $this->client->submitForm('Annuler sans frais');
        self::assertSame(0, $this->entityManager()->getRepository(Invoice::class)->count());

        $this->client->request('GET', '/admin/courses/'.$charged->getId());
        $this->client->submitForm('Annuler avec frais (13,30 €)');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--success', 'frais d\'annulation facturés');
        self::assertSame(1330, $this->findOne(Invoice::class)->getTotalIncludingTax()->cents);
    }

    public function testCancellingWellAheadIsFree(): void
    {
        $this->logIn();
        $ride = $this->bookRide($this->createCustomer(), '+3 days');

        $crawler = $this->client->request('GET', '/admin/courses/'.$ride->getId());

        self::assertCount(0, $crawler->selectButton('Annuler avec frais (13,30 €)'));
        $this->client->submitForm('Annuler la course');
        self::assertSame(0, $this->entityManager()->getRepository(Invoice::class)->count());
    }

    public function testDriverDeclaresANoShowAfterTheGracePeriod(): void
    {
        $driver = $this->createDriver();
        $ride = $this->bookRide($this->createCustomer(), '-20 minutes');
        $this->workflow()->assign($ride, $driver);
        $this->logIn(User::forDriver($driver));

        $this->client->request('GET', '/chauffeur/courses/'.$ride->getId());
        $this->client->submitForm('Client absent');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--success', 'Absence du client enregistrée');
        self::assertSelectorTextContains('h1 .badge', 'Client absent');
        $ride = $this->findOne(Ride::class);
        self::assertSame(RideStatus::NoShow, $ride->getStatus());
        self::assertSame(2660, $this->findOne(Invoice::class)->getTotalIncludingTax()->cents);

        $earnings = static::getContainer()->get(DriverStatements::class)->earnings($this->findOne(Driver::class), new \DateTimeImmutable());
        self::assertSame(1, $earnings->rideCount());
        self::assertSame(1934, $earnings->earnings->cents);
    }

    public function testNoShowCannotBeDeclaredBeforeTheGracePeriod(): void
    {
        $driver = $this->createDriver();
        $ride = $this->bookRide($this->createCustomer(), '+1 hour');
        $this->workflow()->assign($ride, $driver);
        $this->logIn(User::forDriver($driver));

        $crawler = $this->client->request('GET', '/chauffeur/courses/'.$ride->getId());
        self::assertCount(0, $crawler->selectButton('Client absent'));

        $this->client->request('POST', '/chauffeur/courses/'.$ride->getId().'/client-absent', ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'L\'absence du client ne peut être déclarée qu\'à partir de');
        self::assertSame(RideStatus::Assigned, $this->findOne(Ride::class)->getStatus());
    }
}

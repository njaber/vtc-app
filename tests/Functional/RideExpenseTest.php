<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Invoice;
use App\Entity\Ride;
use App\Entity\RideExpense;
use App\Entity\RideExpenseStatus;
use App\Entity\RideExpenseType;
use App\Entity\User;
use Symfony\Component\DomCrawler\Field\FileFormField;

final class RideExpenseTest extends AppWebTestCase
{
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    public function testDriverDeclaresATollAndTheInvoiceWaitsForItsReview(): void
    {
        $ride = $this->rideInProgress();
        $this->declareToll($ride, '5,60');

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Péage de 5,60 € déclaré');
        self::assertSelectorTextContains('#frais', 'À valider');

        $this->client->submitForm('Terminer la course');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'La facture partira une fois vos frais validés.');
        self::assertSame(0, $this->entityManager()->getRepository(Invoice::class)->count());

        $this->logIn();
        $this->client->request('GET', '/admin/frais');
        self::assertSelectorTextContains('.nav__count', '1');
        self::assertSelectorTextContains('table', 'Péage (A1 Senlis)');

        $expense = $this->findOne(RideExpense::class);
        $this->client->request('GET', '/admin/frais/'.$expense->getId().'/justificatif');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');

        $this->client->request('GET', '/admin/frais');
        $this->client->submitForm('Valider');
        self::assertEmailCount(1);
        $this->client->followRedirect();

        $invoice = $this->findOne(Invoice::class);
        self::assertSelectorTextContains('.flash--success', 'Frais validé. Facture '.$invoice->getNumber().' émise.');
        self::assertSame(2660 + 560, $invoice->getTotalIncludingTax()->cents);
        self::assertSame(560, $invoice->getDisbursements()->cents);
        self::assertSame(242, $invoice->getVatAmount()->cents);

        $this->client->request('GET', '/admin/factures/'.$invoice->getId());
        self::assertSelectorTextContains('.invoice__lines', 'Débours : péage (A1 Senlis) (hors TVA)');
        self::assertSelectorTextContains('.invoice__totals', 'Débours (hors TVA)');
    }

    public function testRejectedExpenseIsNotBilled(): void
    {
        $ride = $this->rideInProgress();
        $this->declareToll($ride, '5,60');
        $this->workflow()->complete($this->findOne(Ride::class));
        $this->logIn();

        $this->client->request('GET', '/admin/courses/'.$ride->getId());
        $this->client->submitForm('Refuser', ['motif' => 'Ticket illisible']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('#frais', 'Ticket illisible');
        self::assertSame(RideExpenseStatus::Rejected, $this->findOne(RideExpense::class)->getStatus());
        self::assertSame(2660, $this->findOne(Invoice::class)->getTotalIncludingTax()->cents);
    }

    public function testExpenseNeedsAReceiptAndAPlausibleAmount(): void
    {
        $ride = $this->rideInProgress();

        $this->client->request('GET', '/chauffeur/courses/'.$ride->getId());
        $this->client->submitForm('Déclarer', [
            'ride_expense_data[type]' => RideExpenseType::Parking->value,
            'ride_expense_data[amountCents]' => '900',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#frais', 'Joignez le justificatif.');
        self::assertSelectorTextContains('#frais', 'entre 0,01 € et 500 €');
        self::assertSame(0, $this->entityManager()->getRepository(RideExpense::class)->count());
    }

    public function testExpensesAreClosedOnceTheRideIsInvoiced(): void
    {
        $ride = $this->rideInProgress();
        $this->workflow()->complete($this->findOne(Ride::class));

        $crawler = $this->client->request('GET', '/chauffeur/courses/'.$ride->getId());

        self::assertCount(0, $crawler->selectButton('Déclarer'));
    }

    private function rideInProgress(): Ride
    {
        $driver = $this->createDriver();
        $ride = $this->bookRide($this->createCustomer(), '+1 hour');
        $this->workflow()->assign($ride, $driver);
        $this->workflow()->start($ride);
        $this->logIn(User::forDriver($driver));

        return $ride;
    }

    private function declareToll(Ride $ride, string $amount): void
    {
        $receipt = tempnam(sys_get_temp_dir(), 'ticket');
        file_put_contents((string) $receipt, (string) base64_decode(self::PNG, true));

        $crawler = $this->client->request('GET', '/chauffeur/courses/'.$ride->getId());
        $form = $crawler->selectButton('Déclarer')->form([
            'ride_expense_data[type]' => RideExpenseType::Toll->value,
            'ride_expense_data[amountCents]' => $amount,
            'ride_expense_data[description]' => 'A1 Senlis',
        ]);
        $file = $form['ride_expense_data[receipt]'];
        self::assertInstanceOf(FileFormField::class, $file);
        $file->upload((string) $receipt);
        $this->client->submit($form);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Invoice;
use App\Entity\InvoicePaymentStatus;
use App\Entity\User;

final class BackOfficeBillingTest extends AppWebTestCase
{
    public function testRecordPartialThenFullPayment(): void
    {
        $invoice = $this->completedInvoice();
        $this->logIn();

        $this->client->request('GET', '/admin/factures/'.$invoice->getId());
        $this->client->submitForm('Enregistrer le paiement', [
            'payment[amountCents]' => '10,00',
            'payment[method]' => 'cash',
        ]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', '10,00');
        self::assertSame(InvoicePaymentStatus::PartiallyPaid, $this->reload($invoice)->getPaymentStatus());

        $this->client->submitForm('Enregistrer le paiement', ['payment[method]' => 'card']);
        $this->client->followRedirect();

        self::assertSame(InvoicePaymentStatus::Paid, $this->reload($invoice)->getPaymentStatus());
        self::assertSelectorNotExists('form[name=payment]');
    }

    public function testOverpaymentIsRefused(): void
    {
        $invoice = $this->completedInvoice();
        $this->logIn();

        $this->client->request('GET', '/admin/factures/'.$invoice->getId());
        $this->client->submitForm('Enregistrer le paiement', ['payment[amountCents]' => '100,00']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=payment]', 'dépasse le reste à payer');
        self::assertSame(InvoicePaymentStatus::Unpaid, $this->reload($invoice)->getPaymentStatus());
    }

    public function testDownloadInvoicePdf(): void
    {
        $invoice = $this->completedInvoice();
        $this->logIn();

        $this->client->request('GET', '/admin/factures/'.$invoice->getId().'/pdf');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString('facture-'.$invoice->getNumber().'.pdf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testCustomerCannotDownloadSomeoneElsesPdf(): void
    {
        $invoice = $this->completedInvoice();
        $this->logIn(User::forCustomer($this->createCustomer('other@example.com')));

        $this->client->request('GET', '/mon-compte/factures/'.$invoice->getId().'/pdf');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCreatesDriverAccess(): void
    {
        $driver = $this->createDriver();
        $this->logIn();

        $this->client->request('GET', '/admin/chauffeurs/'.$driver->getId());
        $this->client->submitForm('Créer l\'accès', [
            'account_access[plainPassword][first]' => 'chauffeur1234',
            'account_access[plainPassword][second]' => 'chauffeur1234',
        ]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--success', 'ab-123-cd@example.com');
        $user = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'ab-123-cd@example.com']);
        self::assertContains('ROLE_DRIVER', $user->getRoles());
        self::assertSame($driver->getId(), $user->getDriver()->getId());
    }

    public function testAssigningADriverNotifiesCustomerAndDriver(): void
    {
        $ride = $this->bookRide($this->createCustomer());
        $driver = $this->createDriver();
        $this->logIn();

        $this->client->request('GET', '/admin/courses/'.$ride->getId());
        $this->client->submitForm('Affecter', ['assign_driver[driver]' => (string) $driver->getId()]);

        self::assertEmailCount(2);
        self::assertEmailAddressContains(self::getMailerMessage(0), 'to', 'claire@example.com');
        self::assertEmailAddressContains(self::getMailerMessage(1), 'to', 'ab-123-cd@example.com');
    }

    private function completedInvoice(): Invoice
    {
        $ride = $this->bookRide($this->createCustomer(), '+1 day', 12);
        $this->workflow()->assign($ride, $this->createDriver());
        $this->workflow()->start($ride);
        $this->workflow()->complete($ride);

        return $this->entityManager()->getRepository(Invoice::class)->findOneBy([]);
    }

    private function reload(Invoice $invoice): Invoice
    {
        $this->entityManager()->clear();

        return $this->entityManager()->getRepository(Invoice::class)->find($invoice->getId());
    }
}

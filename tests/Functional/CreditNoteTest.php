<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Billing\OnlinePayment\PaymentGateway;
use App\Billing\OnlinePayment\StripeGateway;
use App\Billing\PaymentData;
use App\Billing\PaymentRecorder;
use App\Entity\CreditNote;
use App\Entity\Invoice;
use App\Entity\InvoicePaymentStatus;
use App\Entity\Payment;
use App\Entity\PaymentMethod;
use App\Entity\User;
use Symfony\Component\Mime\Part\DataPart;

final class CreditNoteTest extends AppWebTestCase
{
    public function testCancellingACashPaidInvoiceIssuesACreditNoteAndAwaitsTheRefund(): void
    {
        $invoice = $this->completedInvoice();
        $this->pay($invoice, PaymentMethod::Cash);
        $this->logIn();

        $this->client->request('GET', '/admin/factures/'.$invoice->getId());
        $this->client->submitForm('Émettre l\'avoir', ['credit_note[reason]' => 'Course facturée deux fois']);
        self::assertResponseRedirects('/admin/factures/'.$invoice->getId(), 303);
        self::assertEmailCount(1);
        $email = self::sentEmail();
        self::assertStringStartsWith('Avoir A-', (string) $email->getSubject());
        $attachments = array_map(static fn (DataPart $part) => $part->getFilename(), $email->getAttachments());
        self::assertMatchesRegularExpression('/^avoir-A-\d{4}-00001\.pdf$/', (string) $attachments[0]);

        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'A-');
        self::assertSelectorTextContains('.flash--error', 'Reste 26,60');
        self::assertSelectorNotExists('form[name=credit_note]');
        self::assertSelectorNotExists('form[name=payment]');

        $this->client->submitForm('Marquer remboursé');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Remboursement de 26,60');

        $this->entityManager()->clear();
        $invoice = $this->findOne(Invoice::class);
        self::assertSame(InvoicePaymentStatus::Cancelled, $invoice->getPaymentStatus());
        self::assertSame(0, $invoice->getAmountToRefund()->cents);
        self::assertNull($this->findOne(Payment::class)->getRefundReference());

        $this->client->request('GET', '/admin/factures/avoirs/'.$invoice->getCreditNote()?->getId().'/pdf');
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
    }

    public function testOnlinePaymentIsRefundedThroughStripe(): void
    {
        $invoice = $this->completedInvoice();
        $this->pay($invoice, PaymentMethod::Online, 'pi_123');
        $this->useGateway(new FakePaymentGateway());
        $this->logIn();

        $this->client->request('GET', '/admin/factures/'.$invoice->getId());
        $this->client->submitForm('Émettre l\'avoir', ['credit_note[reason]' => 'Geste commercial']);
        $this->client->followRedirect();

        self::assertSelectorNotExists('.flash--error');
        self::assertAnySelectorTextContains('.table td', 're_pi_123_2660');
    }

    public function testStripeFailureLeavesTheRefundToRetry(): void
    {
        $invoice = $this->completedInvoice();
        $this->pay($invoice, PaymentMethod::Online, 'pi_456');
        $this->useGateway(new FakePaymentGateway(refundsFail: true));
        $this->logIn();

        $this->client->request('GET', '/admin/factures/'.$invoice->getId());
        $this->client->submitForm('Émettre l\'avoir', ['credit_note[reason]' => 'Erreur de tarif']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'Reste 26,60');
        $this->client->submitForm('Rembourser via Stripe');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'carte expirée');
        self::assertFalse($this->findOne(Payment::class)->isRefunded());
    }

    public function testCustomerSeesAndDownloadsTheCreditNote(): void
    {
        $invoice = $this->completedInvoice();
        $this->logIn();
        $this->client->request('GET', '/admin/factures/'.$invoice->getId());
        $this->client->submitForm('Émettre l\'avoir', ['credit_note[reason]' => 'Annulation commerciale']);
        $creditNote = $this->findOne(CreditNote::class);

        $this->logIn(User::forCustomer($creditNote->getInvoice()->getCustomer() ?? self::fail()));
        $this->client->request('GET', '/mon-compte/factures/'.$invoice->getId());
        self::assertSelectorTextContains('.notice', $creditNote->getNumber());
        self::assertSelectorNotExists('form[action$="/paiement-en-ligne"]');

        $this->client->request('GET', '/mon-compte/avoirs/'.$creditNote->getId().'/pdf');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('avoir-'.$creditNote->getNumber().'.pdf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));

        $this->logIn(User::forCustomer($this->createCustomer('other@example.com')));
        $this->client->request('GET', '/mon-compte/avoirs/'.$creditNote->getId().'/pdf');
        self::assertResponseStatusCodeSame(403);
    }

    public function testExportsShowTheCreditNoteAndTheRefund(): void
    {
        $invoice = $this->completedInvoice();
        $this->pay($invoice, PaymentMethod::Transfer);
        $this->logIn();
        $this->client->request('GET', '/admin/factures/'.$invoice->getId());
        $this->client->submitForm('Émettre l\'avoir', ['credit_note[reason]' => 'Erreur']);
        $this->client->followRedirect();
        $this->client->submitForm('Marquer remboursé');
        $creditNote = $this->findOne(CreditNote::class);
        $today = new \DateTimeImmutable()->format('Y-m-d');

        $this->client->request('GET', \sprintf('/admin/exports/factures.csv?du=%s&au=%s', $today, $today));
        $lines = explode("\n", trim($this->streamedContent()));
        self::assertCount(3, $lines);
        self::assertStringEndsWith(';26,60;0,00;'.$creditNote->getNumber(), $lines[1]);
        self::assertStringStartsWith($creditNote->getNumber().';', $lines[2]);
        self::assertStringEndsWith(';-24,18;-2,42;0,00;-26,60;;;'.$invoice->getNumber(), $lines[2]);

        $this->client->request('GET', \sprintf('/admin/exports/paiements.csv?du=%s&au=%s', $today, $today));
        $lines = explode("\n", trim($this->streamedContent()));
        self::assertCount(3, $lines);
        self::assertStringEndsWith(';-26,60', $lines[2]);

        $this->client->request('GET', \sprintf('/admin/exports/journal-ventes.csv?du=%s&au=%s', $today, $today));
        self::assertCount(7, explode("\n", trim($this->streamedContent())));
    }

    private function completedInvoice(): Invoice
    {
        $ride = $this->bookRide($this->createCustomer(), '+1 hour');
        $workflow = $this->workflow();
        $workflow->assign($ride, $this->createDriver());
        $workflow->start($ride);
        $workflow->complete($ride);

        return $this->findOne(Invoice::class);
    }

    private function pay(Invoice $invoice, PaymentMethod $method, ?string $reference = null): void
    {
        $data = new PaymentData();
        $data->amountCents = $invoice->getBalance()->cents;
        $data->method = $method;
        $data->paidAt = new \DateTimeImmutable('today');
        $data->reference = $reference;
        static::getContainer()->get(PaymentRecorder::class)->record($invoice, $data);
        $this->client->getContainer()->get('mailer.message_logger_listener')->reset();
    }

    private function useGateway(PaymentGateway $gateway): void
    {
        $this->client->disableReboot();
        static::getContainer()->set(StripeGateway::class, $gateway);
    }

    private function streamedContent(): string
    {
        return (string) $this->client->getInternalResponse()->getContent();
    }
}

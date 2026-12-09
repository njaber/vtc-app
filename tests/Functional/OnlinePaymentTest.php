<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Billing\OnlinePayment\CompletedCheckout;
use App\Billing\OnlinePayment\PaymentGateway;
use App\Billing\OnlinePayment\StripeGateway;
use App\Entity\Invoice;
use App\Entity\InvoicePaymentStatus;
use App\Entity\Payment;
use App\Entity\PaymentMethod;
use App\Entity\User;

final class OnlinePaymentTest extends AppWebTestCase
{
    public function testStripeWebhookRecordsThePaymentOnce(): void
    {
        $invoice = $this->completedInvoice();
        $payload = $this->checkoutCompleted($invoice, 2660, 'pi_123');

        $this->postWebhook($payload);
        self::assertResponseStatusCodeSame(204);
        $this->postWebhook($payload);
        self::assertResponseStatusCodeSame(204);

        $this->entityManager()->clear();
        $invoice = $this->findOne(Invoice::class);
        self::assertSame(InvoicePaymentStatus::Paid, $invoice->getPaymentStatus());
        self::assertCount(1, $this->entityManager()->getRepository(Payment::class)->findAll());
        $payment = $this->findOne(Payment::class);
        self::assertSame(PaymentMethod::Online, $payment->getMethod());
        self::assertSame('pi_123', $payment->getReference());
    }

    public function testOverpaymentIsNotRecorded(): void
    {
        $invoice = $this->completedInvoice();

        $this->postWebhook($this->checkoutCompleted($invoice, 99999, 'pi_trop'));

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->entityManager()->getRepository(Payment::class)->findAll());
    }

    public function testForgedSignatureIsRejected(): void
    {
        $this->postWebhook($this->checkoutCompleted($this->completedInvoice(), 2660, 'pi_faux'), secret: 'whsec_autre');

        self::assertResponseStatusCodeSame(400);
        self::assertSame([], $this->entityManager()->getRepository(Payment::class)->findAll());
    }

    public function testOtherEventsAreIgnored(): void
    {
        $this->postWebhook((string) json_encode(['id' => 'evt_1', 'type' => 'customer.created', 'created' => time(), 'data' => ['object' => []]]));

        self::assertResponseStatusCodeSame(204);
    }

    public function testCustomerIsRedirectedToCheckout(): void
    {
        $invoice = $this->completedInvoice();
        $this->client->disableReboot();
        static::getContainer()->set(StripeGateway::class, new class implements PaymentGateway {
            public function isEnabled(): bool
            {
                return true;
            }

            public function checkoutUrl(Invoice $invoice, string $successUrl, string $cancelUrl): string
            {
                return 'https://checkout.stripe.test/'.$invoice->getNumber().'?retour='.urlencode($successUrl);
            }

            public function completedCheckout(string $payload, string $signature): ?CompletedCheckout
            {
                return null;
            }
        });
        $this->logIn($this->userFor($invoice));

        $crawler = $this->client->request('GET', '/mon-compte/factures/'.$invoice->getId());
        $this->client->submit($crawler->selectButton('Payer 26,60 € en ligne')->form());

        self::assertResponseStatusCodeSame(303);
        self::assertSame(
            'https://checkout.stripe.test/'.$invoice->getNumber().'?retour='.urlencode('http://localhost/mon-compte/factures/'.$invoice->getId().'?paiement=ok'),
            $this->client->getResponse()->headers->get('Location'),
        );
    }

    public function testAdminCannotRecordAnOnlinePaymentByHand(): void
    {
        $invoice = $this->completedInvoice();
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/factures/'.$invoice->getId());

        self::assertSame(['card', 'cash', 'transfer'], $crawler->filter('#payment_method option')->extract(['value']));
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

    private function userFor(Invoice $invoice): User
    {
        return User::forCustomer($invoice->getRide()->getCustomer());
    }

    private function checkoutCompleted(Invoice $invoice, int $amountCents, string $paymentIntent): string
    {
        return (string) json_encode([
            'id' => 'evt_'.$paymentIntent,
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'created' => time(),
            'data' => ['object' => [
                'id' => 'cs_test_1',
                'object' => 'checkout.session',
                'payment_status' => 'paid',
                'amount_total' => $amountCents,
                'payment_intent' => $paymentIntent,
                'metadata' => ['invoice_id' => (string) $invoice->getId()],
            ]],
        ]);
    }

    private function postWebhook(string $payload, string $secret = 'whsec_test'): void
    {
        $timestamp = time();
        $signature = \sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp.'.'.$payload, $secret));

        $this->client->request('POST', '/webhooks/stripe', server: ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], content: $payload);
    }
}

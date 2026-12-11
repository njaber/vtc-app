<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Billing\OnlinePayment\StripeGateway;
use App\Entity\Driver;
use App\Entity\Ride;
use App\Entity\Tip;
use App\Entity\User;
use App\Payroll\DriverStatements;

final class TipTest extends AppWebTestCase
{
    public function testCustomerIsSentToCheckoutForATip(): void
    {
        $ride = $this->completedRide();
        $this->client->disableReboot();
        static::getContainer()->set(StripeGateway::class, new FakePaymentGateway());
        $this->logIn(User::forCustomer($ride->getCustomer()));

        $this->client->request('GET', '/mon-compte/courses/'.$ride->getId());
        self::assertSelectorTextContains('#pourboire h2', 'Laisser un pourboire à Nicolas');
        $this->client->submitForm('5 €');

        self::assertResponseStatusCodeSame(303);
        self::assertStringStartsWith('https://checkout.stripe.test/pourboire/'.$ride->getReference().'/500?retour=', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testTipAmountIsBounded(): void
    {
        $ride = $this->completedRide();
        $this->logIn(User::forCustomer($ride->getCustomer()));

        $this->client->request('POST', '/mon-compte/courses/'.$ride->getId().'/pourboire', ['_token' => 'csrf-token', 'montant' => '500'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--error', 'Le pourboire doit être compris entre 1 € et 100 €.');
    }

    public function testStripeNotificationRecordsTheTipOnceAndItReachesTheStatement(): void
    {
        $ride = $this->completedRide();
        $payload = (string) json_encode([
            'id' => 'evt_tip',
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'created' => time(),
            'data' => ['object' => [
                'id' => 'cs_test_tip',
                'object' => 'checkout.session',
                'payment_status' => 'paid',
                'amount_total' => 500,
                'payment_intent' => 'pi_tip',
                'metadata' => ['tip_ride_id' => (string) $ride->getId()],
            ]],
        ]);

        $this->postWebhook($payload);
        self::assertResponseStatusCodeSame(204);
        $this->postWebhook($payload);

        self::assertSame(1, $this->entityManager()->getRepository(Tip::class)->count());
        $tip = $this->findOne(Tip::class);
        self::assertSame(500, $tip->getAmount()->cents);

        $earnings = static::getContainer()->get(DriverStatements::class)->earnings($this->findOne(Driver::class), new \DateTimeImmutable());
        self::assertSame(500, $earnings->tipsTotal->cents);
        self::assertSame($earnings->earnings->cents + 500, $earnings->totalDue()->cents);

        $this->logIn(User::forCustomer($this->findOne(Ride::class)->getCustomer()));
        $this->client->request('GET', '/mon-compte/courses/'.$ride->getId());
        self::assertSelectorTextContains('#pourboire', 'Votre pourboire de 5,00 € a été reversé à Nicolas.');
        self::assertSelectorNotExists('#pourboire form');
    }

    private function completedRide(): Ride
    {
        $customer = $this->createCustomer();
        $ride = $this->bookRide($customer, '+1 hour');
        $this->workflow()->assign($ride, $this->createDriver());
        $this->workflow()->start($ride);
        $this->workflow()->complete($ride);

        return $ride;
    }

    private function postWebhook(string $payload): void
    {
        $timestamp = time();
        $signature = \sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test'));

        $this->client->request('POST', '/webhooks/stripe', server: ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], content: $payload);
    }
}

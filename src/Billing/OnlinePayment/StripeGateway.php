<?php

declare(strict_types=1);

namespace App\Billing\OnlinePayment;

use App\Entity\Invoice;
use App\Entity\Ride;
use App\Shared\Money;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Webhook;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsAlias(PaymentGateway::class)]
final readonly class StripeGateway implements PaymentGateway
{
    public function __construct(
        #[Autowire(env: 'STRIPE_SECRET_KEY')]
        #[\SensitiveParameter]
        private string $secretKey,
        #[Autowire(env: 'STRIPE_WEBHOOK_SECRET')]
        #[\SensitiveParameter]
        private string $webhookSecret,
    ) {
    }

    public function isEnabled(): bool
    {
        return '' !== $this->secretKey;
    }

    public function checkoutUrl(Invoice $invoice, string $successUrl, string $cancelUrl): string
    {
        return $this->createSession(
            [CheckoutPurpose::Invoice->value => (string) $invoice->getId(), 'invoice_number' => $invoice->getNumber()],
            $invoice->getBilledEmail(),
            $invoice->getBalance(),
            \sprintf('Facture %s', $invoice->getNumber()),
            $invoice->getDescription(),
            $successUrl,
            $cancelUrl,
        );
    }

    public function tipCheckoutUrl(Ride $ride, Money $amount, string $successUrl, string $cancelUrl): string
    {
        return $this->createSession(
            [CheckoutPurpose::Tip->value => (string) $ride->getId(), 'ride_reference' => $ride->getReference()],
            (string) $ride->getCustomer()->getEmail(),
            $amount,
            \sprintf('Pourboire pour la course %s', $ride->getReference()),
            \sprintf('Reversé intégralement à %s', $ride->getDriver()?->getFirstName() ?? 'votre chauffeur'),
            $successUrl,
            $cancelUrl,
        );
    }

    /**
     * @param array<string, string> $metadata
     */
    private function createSession(array $metadata, string $email, Money $amount, string $name, string $description, string $successUrl, string $cancelUrl): string
    {
        if (!$this->isEnabled()) {
            throw new OnlinePaymentFailed('Le paiement en ligne n\'est pas configuré.');
        }

        try {
            $session = new StripeClient($this->secretKey)->checkout->sessions->create([
                'mode' => 'payment',
                'locale' => 'fr',
                'customer_email' => $email,
                'client_reference_id' => (string) reset($metadata),
                'metadata' => $metadata,
                'payment_intent_data' => ['metadata' => $metadata],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => 'eur',
                        'unit_amount' => $amount->cents,
                        'product_data' => ['name' => $name, 'description' => $description],
                    ],
                ]],
                'success_url' => $successUrl,
                'cancel_url' => $cancelUrl,
            ]);
        } catch (ApiErrorException $e) {
            throw new OnlinePaymentFailed('Le paiement en ligne est momentanément indisponible.', previous: $e);
        }

        return (string) $session->url;
    }

    public function completedCheckout(string $payload, string $signature): ?CompletedCheckout
    {
        try {
            $event = Webhook::constructEvent($payload, $signature, $this->webhookSecret)->toArray();
        } catch (\UnexpectedValueException|SignatureVerificationException $e) {
            throw new OnlinePaymentFailed('Notification Stripe invalide.', previous: $e);
        }

        $data = $event['data'] ?? null;
        $session = \is_array($data) ? ($data['object'] ?? null) : null;
        if ('checkout.session.completed' !== ($event['type'] ?? null) || !\is_array($session) || 'paid' !== ($session['payment_status'] ?? null)) {
            return null;
        }

        $metadata = \is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $purpose = null;
        $subjectId = null;
        foreach (CheckoutPurpose::cases() as $case) {
            if (is_numeric($metadata[$case->value] ?? null)) {
                $purpose = $case;
                $subjectId = (int) $metadata[$case->value];
            }
        }
        $amount = $session['amount_total'] ?? null;
        $reference = $session['payment_intent'] ?? $session['id'] ?? null;
        $created = $event['created'] ?? null;
        if (null === $purpose || null === $subjectId || !\is_int($amount) || !\is_string($reference) || !\is_int($created)) {
            throw new OnlinePaymentFailed('Session Stripe incomplète.');
        }

        return new CompletedCheckout($purpose, $subjectId, $amount, $reference, new \DateTimeImmutable('@'.$created)->setTimezone(new \DateTimeZone(date_default_timezone_get())));
    }

    public function refund(string $paymentReference, Money $amount): string
    {
        if (!$this->isEnabled()) {
            throw new OnlinePaymentFailed('Le paiement en ligne n\'est pas configuré.');
        }
        if (!str_starts_with($paymentReference, 'pi_')) {
            throw new OnlinePaymentFailed(\sprintf('La référence « %s » n\'est pas un paiement Stripe remboursable.', $paymentReference));
        }

        try {
            $refund = new StripeClient($this->secretKey)->refunds->create(
                ['payment_intent' => $paymentReference, 'amount' => $amount->cents],
                ['idempotency_key' => \sprintf('refund-%s-%d', $paymentReference, $amount->cents)],
            );
        } catch (ApiErrorException $e) {
            throw new OnlinePaymentFailed('Le remboursement Stripe a échoué : '.$e->getMessage(), previous: $e);
        }

        return $refund->id;
    }
}

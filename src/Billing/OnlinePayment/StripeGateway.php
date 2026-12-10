<?php

declare(strict_types=1);

namespace App\Billing\OnlinePayment;

use App\Entity\Invoice;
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
        if (!$this->isEnabled()) {
            throw new OnlinePaymentFailed('Le paiement en ligne n\'est pas configuré.');
        }

        $metadata = ['invoice_id' => (string) $invoice->getId(), 'invoice_number' => $invoice->getNumber()];

        try {
            $session = new StripeClient($this->secretKey)->checkout->sessions->create([
                'mode' => 'payment',
                'locale' => 'fr',
                'customer_email' => $invoice->getBilledEmail(),
                'client_reference_id' => (string) $invoice->getId(),
                'metadata' => $metadata,
                'payment_intent_data' => ['metadata' => $metadata],
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => 'eur',
                        'unit_amount' => $invoice->getBalance()->cents,
                        'product_data' => [
                            'name' => \sprintf('Facture %s', $invoice->getNumber()),
                            'description' => $invoice->getDescription(),
                        ],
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

        $metadata = $session['metadata'] ?? null;
        $invoiceId = \is_array($metadata) ? ($metadata['invoice_id'] ?? null) : null;
        $amount = $session['amount_total'] ?? null;
        $reference = $session['payment_intent'] ?? $session['id'] ?? null;
        $created = $event['created'] ?? null;
        if (!is_numeric($invoiceId) || !\is_int($amount) || !\is_string($reference) || !\is_int($created)) {
            throw new OnlinePaymentFailed('Session Stripe incomplète.');
        }

        return new CompletedCheckout((int) $invoiceId, $amount, $reference, new \DateTimeImmutable('@'.$created)->setTimezone(new \DateTimeZone(date_default_timezone_get())));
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

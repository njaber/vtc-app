<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Billing\OnlinePayment\CompletedCheckout;
use App\Billing\OnlinePayment\OnlinePaymentFailed;
use App\Billing\OnlinePayment\PaymentGateway;
use App\Entity\Invoice;
use App\Entity\Ride;
use App\Shared\Money;

final class FakePaymentGateway implements PaymentGateway
{
    public function __construct(
        private readonly bool $refundsFail = false,
    ) {
    }

    public function isEnabled(): bool
    {
        return true;
    }

    public function checkoutUrl(Invoice $invoice, string $successUrl, string $cancelUrl): string
    {
        return 'https://checkout.stripe.test/'.$invoice->getNumber().'?retour='.urlencode($successUrl);
    }

    public function tipCheckoutUrl(Ride $ride, Money $amount, string $successUrl, string $cancelUrl): string
    {
        return \sprintf('https://checkout.stripe.test/pourboire/%s/%d?retour=%s', $ride->getReference(), $amount->cents, urlencode($successUrl));
    }

    public function completedCheckout(string $payload, string $signature): ?CompletedCheckout
    {
        return null;
    }

    public function refund(string $paymentReference, Money $amount): string
    {
        if ($this->refundsFail) {
            throw new OnlinePaymentFailed('Le remboursement Stripe a échoué : carte expirée.');
        }

        return \sprintf('re_%s_%d', $paymentReference, $amount->cents);
    }
}

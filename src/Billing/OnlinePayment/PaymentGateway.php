<?php

declare(strict_types=1);

namespace App\Billing\OnlinePayment;

use App\Entity\Invoice;
use App\Entity\Ride;
use App\Shared\Money;

interface PaymentGateway
{
    public function isEnabled(): bool;

    public function checkoutUrl(Invoice $invoice, string $successUrl, string $cancelUrl): string;

    public function tipCheckoutUrl(Ride $ride, Money $amount, string $successUrl, string $cancelUrl): string;

    public function completedCheckout(string $payload, string $signature): ?CompletedCheckout;

    public function refund(string $paymentReference, Money $amount): string;
}

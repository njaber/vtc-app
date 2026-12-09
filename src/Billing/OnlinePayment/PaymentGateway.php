<?php

declare(strict_types=1);

namespace App\Billing\OnlinePayment;

use App\Entity\Invoice;

interface PaymentGateway
{
    public function isEnabled(): bool;

    public function checkoutUrl(Invoice $invoice, string $successUrl, string $cancelUrl): string;

    public function completedCheckout(string $payload, string $signature): ?CompletedCheckout;
}

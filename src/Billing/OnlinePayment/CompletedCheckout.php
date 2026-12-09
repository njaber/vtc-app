<?php

declare(strict_types=1);

namespace App\Billing\OnlinePayment;

final readonly class CompletedCheckout
{
    public function __construct(
        public int $invoiceId,
        public int $amountCents,
        public string $reference,
        public \DateTimeImmutable $paidAt,
    ) {
    }
}

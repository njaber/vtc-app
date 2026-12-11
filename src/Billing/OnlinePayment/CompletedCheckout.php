<?php

declare(strict_types=1);

namespace App\Billing\OnlinePayment;

final readonly class CompletedCheckout
{
    public function __construct(
        public CheckoutPurpose $purpose,
        public int $subjectId,
        public int $amountCents,
        public string $reference,
        public \DateTimeImmutable $paidAt,
    ) {
    }
}

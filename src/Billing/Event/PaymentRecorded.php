<?php

declare(strict_types=1);

namespace App\Billing\Event;

use App\Entity\Payment;

final readonly class PaymentRecorded
{
    public function __construct(
        public Payment $payment,
    ) {
    }
}

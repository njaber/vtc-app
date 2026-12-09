<?php

declare(strict_types=1);

namespace App\Billing\Event;

use App\Entity\Invoice;

final readonly class InvoiceReminderDue
{
    public function __construct(
        public Invoice $invoice,
    ) {
    }
}

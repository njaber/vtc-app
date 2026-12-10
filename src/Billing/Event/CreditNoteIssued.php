<?php

declare(strict_types=1);

namespace App\Billing\Event;

use App\Entity\CreditNote;

final readonly class CreditNoteIssued
{
    public function __construct(
        public CreditNote $creditNote,
    ) {
    }
}

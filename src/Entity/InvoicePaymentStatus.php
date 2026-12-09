<?php

declare(strict_types=1);

namespace App\Entity;

enum InvoicePaymentStatus: string
{
    case Unpaid = 'unpaid';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'À régler',
            self::PartiallyPaid => 'Partiellement réglée',
            self::Paid => 'Réglée',
        };
    }
}

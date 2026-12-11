<?php

declare(strict_types=1);

namespace App\Entity;

enum QuoteStatus: string
{
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Envoyé',
            self::Accepted => 'Accepté',
            self::Declined => 'Refusé',
            self::Expired => 'Expiré',
            self::Cancelled => 'Retiré',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Entity;

enum RideStatus: string
{
    case Booked = 'booked';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::Booked => 'Réservée',
            self::Assigned => 'Chauffeur affecté',
            self::InProgress => 'En cours',
            self::Completed => 'Terminée',
            self::Cancelled => 'Annulée',
            self::NoShow => 'Client absent',
        };
    }

    public function isFinal(): bool
    {
        return \in_array($this, [self::Completed, self::Cancelled, self::NoShow], true);
    }
}

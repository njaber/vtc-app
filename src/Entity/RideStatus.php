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

    public function label(): string
    {
        return match ($this) {
            self::Booked => 'Réservée',
            self::Assigned => 'Chauffeur affecté',
            self::InProgress => 'En cours',
            self::Completed => 'Terminée',
            self::Cancelled => 'Annulée',
        };
    }

    public function canBeAssigned(): bool
    {
        return \in_array($this, [self::Booked, self::Assigned], true);
    }

    public function canBeStarted(): bool
    {
        return self::Assigned === $this;
    }

    public function canBeCompleted(): bool
    {
        return self::InProgress === $this;
    }

    public function canBeCancelled(): bool
    {
        return \in_array($this, [self::Booked, self::Assigned], true);
    }

    public function isFinal(): bool
    {
        return \in_array($this, [self::Completed, self::Cancelled], true);
    }
}

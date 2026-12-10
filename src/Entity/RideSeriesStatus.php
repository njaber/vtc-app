<?php

declare(strict_types=1);

namespace App\Entity;

enum RideSeriesStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Ended = 'ended';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Suspended => 'Suspendue',
            self::Ended => 'Terminée',
        };
    }
}

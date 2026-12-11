<?php

declare(strict_types=1);

namespace App\Entity;

enum RideExpenseType: string
{
    case Toll = 'toll';
    case Parking = 'parking';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Toll => 'Péage',
            self::Parking => 'Stationnement',
            self::Other => 'Autre frais',
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Pricing;

enum TimeSurcharge: string
{
    case Night = 'night';
    case Holiday = 'holiday';
    case Peak = 'peak';

    public function label(): string
    {
        return match ($this) {
            self::Night => 'Majoration de nuit',
            self::Holiday => 'Majoration dimanche et jours fériés',
            self::Peak => 'Majoration heures de pointe',
        };
    }
}

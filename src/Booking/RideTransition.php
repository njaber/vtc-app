<?php

declare(strict_types=1);

namespace App\Booking;

enum RideTransition: string
{
    case Assign = 'assign';
    case Start = 'start';
    case Complete = 'complete';
    case Cancel = 'cancel';
    case NoShow = 'no_show';

    public function verb(): string
    {
        return match ($this) {
            self::Assign => 'affecter un chauffeur à',
            self::Start => 'démarrer',
            self::Complete => 'terminer',
            self::Cancel => 'annuler',
            self::NoShow => 'déclarer le client absent pour',
        };
    }
}

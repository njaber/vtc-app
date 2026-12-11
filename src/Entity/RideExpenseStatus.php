<?php

declare(strict_types=1);

namespace App\Entity;

enum RideExpenseStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'À valider',
            self::Approved => 'Validé',
            self::Rejected => 'Refusé',
        };
    }
}

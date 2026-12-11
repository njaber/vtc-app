<?php

declare(strict_types=1);

namespace App\Entity;

enum MaintenanceStatus: string
{
    case Planned = 'planned';
    case DueSoon = 'due_soon';
    case Overdue = 'overdue';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Prévu',
            self::DueSoon => 'À faire bientôt',
            self::Overdue => 'En retard',
            self::Done => 'Fait',
        };
    }
}

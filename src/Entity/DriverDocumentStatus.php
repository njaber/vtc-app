<?php

declare(strict_types=1);

namespace App\Entity;

enum DriverDocumentStatus: string
{
    case Valid = 'valid';
    case ExpiringSoon = 'expiring';
    case Expired = 'expired';
    case Missing = 'missing';

    public function label(): string
    {
        return match ($this) {
            self::Valid => 'Valide',
            self::ExpiringSoon => 'Expire bientôt',
            self::Expired => 'Expiré',
            self::Missing => 'Manquant',
        };
    }

    public function blocksAssignment(): bool
    {
        return self::Expired === $this || self::Missing === $this;
    }
}

<?php

declare(strict_types=1);

namespace App\Entity;

enum PaymentMethod: string
{
    case Card = 'card';
    case Cash = 'cash';
    case Transfer = 'transfer';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::Card => 'Carte bancaire',
            self::Cash => 'Espèces',
            self::Transfer => 'Virement',
            self::Online => 'Paiement en ligne',
        };
    }

    public function isManual(): bool
    {
        return self::Online !== $this;
    }
}

<?php

declare(strict_types=1);

namespace App\Billing;

use App\Shared\Money;

final class InvalidPayment extends \DomainException
{
    public static function notPositive(): self
    {
        return new self('Le montant d\'un paiement doit être positif.');
    }

    public static function exceedsBalance(Money $balance): self
    {
        return new self(\sprintf('Le paiement dépasse le reste à payer (%s).', $balance->format()));
    }
}

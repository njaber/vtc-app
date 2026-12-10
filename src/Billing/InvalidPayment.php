<?php

declare(strict_types=1);

namespace App\Billing;

use App\Entity\CreditNote;
use App\Entity\Payment;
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

    public static function invoiceCancelled(CreditNote $creditNote): self
    {
        return new self(\sprintf('La facture est annulée par l\'avoir %s.', $creditNote->getNumber()));
    }

    public static function notRefundable(Payment $payment): self
    {
        return new self($payment->isRefunded() ? 'Ce paiement est déjà remboursé.' : 'Seuls les paiements d\'une facture annulée par avoir se remboursent.');
    }
}

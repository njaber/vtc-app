<?php

declare(strict_types=1);

namespace App\Api\View;

use App\Entity\Invoice;

final readonly class InvoiceView
{
    private function __construct(
        public string $number,
        public \DateTimeImmutable $issuedAt,
        public MoneyView $total,
        public MoneyView $balance,
        public string $paymentStatus,
    ) {
    }

    public static function of(Invoice $invoice): self
    {
        return new self(
            $invoice->getNumber(),
            $invoice->getIssuedAt(),
            MoneyView::of($invoice->getTotalIncludingTax()),
            MoneyView::of($invoice->getBalance()),
            $invoice->getPaymentStatus()->value,
        );
    }
}

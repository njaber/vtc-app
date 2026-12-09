<?php

declare(strict_types=1);

namespace App\Billing;

use App\Repository\InvoiceRepository;

final readonly class InvoiceNumberGenerator
{
    public function __construct(
        private InvoiceRepository $invoices,
    ) {
    }

    public function next(\DateTimeImmutable $issuedAt): string
    {
        $year = (int) $issuedAt->format('Y');
        $last = $this->invoices->lastNumberForYear($year);
        $sequence = null === $last ? 1 : (int) substr($last, -5) + 1;

        return \sprintf('F-%d-%05d', $year, $sequence);
    }
}

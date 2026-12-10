<?php

declare(strict_types=1);

namespace App\Billing;

use App\Repository\CreditNoteRepository;
use App\Repository\DriverStatementRepository;
use App\Repository\InvoiceRepository;

final readonly class InvoiceNumberGenerator
{
    public function __construct(
        private InvoiceRepository $invoices,
        private CreditNoteRepository $creditNotes,
        private DriverStatementRepository $driverStatements,
    ) {
    }

    public function next(\DateTimeImmutable $issuedAt): string
    {
        $year = (int) $issuedAt->format('Y');

        return self::format('F', $year, $this->invoices->lastNumberForYear($year));
    }

    public function nextCreditNote(\DateTimeImmutable $issuedAt): string
    {
        $year = (int) $issuedAt->format('Y');

        return self::format('A', $year, $this->creditNotes->lastNumberForYear($year));
    }

    public function nextDriverStatement(\DateTimeImmutable $issuedAt): string
    {
        $year = (int) $issuedAt->format('Y');

        return self::format('R', $year, $this->driverStatements->lastNumberForYear($year));
    }

    private static function format(string $prefix, int $year, ?string $last): string
    {
        $sequence = null === $last ? 1 : (int) substr($last, -5) + 1;

        return \sprintf('%s-%d-%05d', $prefix, $year, $sequence);
    }
}

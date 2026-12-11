<?php

declare(strict_types=1);

namespace App\Billing;

use App\Repository\CreditNoteRepository;
use App\Repository\DriverStatementRepository;
use App\Repository\InvoiceRepository;
use App\Repository\QuoteRepository;

final readonly class InvoiceNumberGenerator
{
    public function __construct(
        private InvoiceRepository $invoices,
        private CreditNoteRepository $creditNotes,
        private DriverStatementRepository $driverStatements,
        private QuoteRepository $quotes,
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

    public function nextQuote(\DateTimeImmutable $issuedAt): string
    {
        $year = (int) $issuedAt->format('Y');

        return self::format('D', $year, $this->quotes->lastNumberForYear($year));
    }

    private static function format(string $prefix, int $year, ?string $last): string
    {
        $sequence = null === $last ? 1 : (int) substr($last, -5) + 1;

        return \sprintf('%s-%d-%05d', $prefix, $year, $sequence);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\InvoiceNumberGenerator;
use App\Repository\CreditNoteRepository;
use App\Repository\DriverStatementRepository;
use App\Repository\InvoiceRepository;
use App\Repository\QuoteRepository;
use PHPUnit\Framework\TestCase;

final class InvoiceNumberGeneratorTest extends TestCase
{
    public function testFirstNumberOfTheYear(): void
    {
        $generator = $this->generator(lastInvoice: null);

        self::assertSame('F-2027-00001', $generator->next(new \DateTimeImmutable('2027-01-01')));
    }

    public function testIncrementsLastNumber(): void
    {
        $generator = $this->generator(lastInvoice: 'F-2026-00041');

        self::assertSame('F-2026-00042', $generator->next(new \DateTimeImmutable('2026-12-24')));
    }

    public function testCreditNotesHaveTheirOwnSequence(): void
    {
        $generator = $this->generator(lastInvoice: 'F-2026-00041', lastCreditNote: 'A-2026-00002');

        self::assertSame('A-2026-00003', $generator->nextCreditNote(new \DateTimeImmutable('2026-12-24')));
        self::assertSame('A-2027-00001', $this->generator(lastInvoice: null)->nextCreditNote(new \DateTimeImmutable('2027-01-01')));
    }

    public function testDriverStatementsHaveTheirOwnSequence(): void
    {
        self::assertSame('R-2026-00008', $this->generator(lastInvoice: 'F-2026-00041')->nextDriverStatement(new \DateTimeImmutable('2026-12-24')));
    }

    public function testQuotesHaveTheirOwnSequence(): void
    {
        self::assertSame('D-2026-00001', $this->generator(lastInvoice: 'F-2026-00041')->nextQuote(new \DateTimeImmutable('2026-12-24')));
    }

    private function generator(?string $lastInvoice, ?string $lastCreditNote = null): InvoiceNumberGenerator
    {
        $invoices = $this->createStub(InvoiceRepository::class);
        $invoices->method('lastNumberForYear')->willReturn($lastInvoice);
        $creditNotes = $this->createStub(CreditNoteRepository::class);
        $creditNotes->method('lastNumberForYear')->willReturn($lastCreditNote);

        $statements = $this->createStub(DriverStatementRepository::class);
        $statements->method('lastNumberForYear')->willReturn('R-2026-00007');

        $quotes = $this->createStub(QuoteRepository::class);
        $quotes->method('lastNumberForYear')->willReturn(null);

        return new InvoiceNumberGenerator($invoices, $creditNotes, $statements, $quotes);
    }
}

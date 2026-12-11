<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Accounting\AccountingExports;
use App\Accounting\Period;
use App\Shared\Money;
use PHPUnit\Framework\TestCase;

final class AccountingTest extends TestCase
{
    public function testPeriodIncludesItsLastDay(): void
    {
        $period = Period::between(new \DateTimeImmutable('2026-11-01 15:00'), new \DateTimeImmutable('2026-11-30'));

        self::assertSame('2026-11-01 00:00', $period->from->format('Y-m-d H:i'));
        self::assertSame('2026-12-01 00:00', $period->until->format('Y-m-d H:i'));
        self::assertSame('2026-11-01_2026-11-30', $period->slug());
    }

    public function testMonthBefore(): void
    {
        $period = Period::monthBefore(new \DateTimeImmutable('2027-01-15'));

        self::assertSame('2026-12-01_2026-12-31', $period->slug());
    }

    public function testReversedPeriodIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Period::between(new \DateTimeImmutable('2026-11-30'), new \DateTimeImmutable('2026-11-01'));
    }

    public function testJournalLinesAreBalanced(): void
    {
        $lines = AccountingExports::journalLines('F-2026-00001', new \DateTimeImmutable('2026-11-18'), 'Claire Martin', Money::fromCents(2516), 10);

        self::assertSame(['411000', '706000', '445710'], array_column($lines, 3));
        self::assertSame(['25,16', '', ''], array_column($lines, 5));
        self::assertSame(['', '22,87', '2,29'], array_column($lines, 6));
    }

    public function testDisbursementsGoToTheirOwnAccountOutsideVat(): void
    {
        $lines = AccountingExports::journalLines('F-2026-00002', new \DateTimeImmutable('2026-11-18'), 'Claire Martin', Money::fromCents(4960), 10, Money::fromCents(560));

        self::assertSame(['411000', '706000', '445710', '467000'], array_column($lines, 3));
        self::assertSame(['49,60', '', '', ''], array_column($lines, 5));
        self::assertSame(['', '40,00', '4,00', '5,60'], array_column($lines, 6));
    }

    public function testCreditNoteLinesReverseTheInvoice(): void
    {
        $lines = AccountingExports::journalLines('A-2026-00001', new \DateTimeImmutable('2026-12-28'), 'Claire Martin', Money::fromCents(2516), 10, creditNote: true);

        self::assertSame(['411000', '706000', '445710'], array_column($lines, 3));
        self::assertSame(['', '22,87', '2,29'], array_column($lines, 5));
        self::assertSame(['25,16', '', ''], array_column($lines, 6));
        self::assertStringStartsWith('Avoir A-2026-00001', $lines[0][4]);
    }
}

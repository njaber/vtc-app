<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Booking\RideMarkingStore;
use App\Entity\CreditNote;
use App\Entity\Invoice;
use App\Entity\RideExpenseStatus;
use App\Entity\RideExpenseType;
use App\Shared\Money;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class RideExpenseTest extends TestCase
{
    public function testExpensesAreDeclaredDuringOrAfterTheRide(): void
    {
        $ride = RideFactory::ride();

        $this->expectException(\DomainException::class);
        $ride->declareExpense(RideExpenseType::Toll, Money::fromCents(560), null, null, new \DateTimeImmutable());
    }

    public function testPendingExpenseBlocksInvoicing(): void
    {
        $ride = RideFactory::completedRide(4400);
        $ride->declareExpense(RideExpenseType::Toll, Money::fromCents(560), 'A1', null, new \DateTimeImmutable('2026-12-24 09:40'));

        self::assertTrue($ride->hasPendingExpenses());

        $this->expectException(\DomainException::class);
        Invoice::forRide('F-2026-00001', $ride, 10, new \DateTimeImmutable('2026-12-24 10:00'));
    }

    public function testApprovedExpensesAreDisbursementsOutsideVat(): void
    {
        $ride = RideFactory::completedRide(4400);
        $toll = $ride->declareExpense(RideExpenseType::Toll, Money::fromCents(560), 'A1', null, new \DateTimeImmutable('2026-12-24 09:40'));
        $parking = $ride->declareExpense(RideExpenseType::Parking, Money::fromCents(900), null, null, new \DateTimeImmutable('2026-12-24 09:41'));
        $toll->approve(new \DateTimeImmutable('2026-12-24 10:00'));
        $parking->reject('Pas de ticket lisible', new \DateTimeImmutable('2026-12-24 10:00'));

        $invoice = Invoice::forRide('F-2026-00001', $ride, 10, new \DateTimeImmutable('2026-12-24 10:00'));

        self::assertSame(4960, $invoice->getTotalIncludingTax()->cents);
        self::assertSame(560, $invoice->getDisbursements()->cents);
        self::assertSame(4000, $invoice->getTotalExcludingTax()->cents);
        self::assertSame(400, $invoice->getVatAmount()->cents);
        self::assertSame(['description' => 'Débours : péage (A1)', 'disbursement' => true], array_intersect_key($invoice->getLines()[1], ['description' => 0, 'disbursement' => 0]));
        self::assertSame(560, $ride->getApprovedExpensesTotal()->cents);
        self::assertSame(RideExpenseStatus::Rejected, $parking->getStatus());

        $creditNote = new CreditNote('A-2026-00001', $invoice, 'Erreur', new \DateTimeImmutable('2026-12-26'));
        self::assertSame(560, $creditNote->getDisbursements()->cents);
        self::assertSame(400, $creditNote->getVatAmount()->cents);
    }

    public function testAnExpenseIsReviewedOnceAndRejectionNeedsAReason(): void
    {
        $ride = RideFactory::completedRide();
        $expense = $ride->declareExpense(RideExpenseType::Toll, Money::fromCents(560), null, null, new \DateTimeImmutable());

        try {
            $expense->reject('  ', new \DateTimeImmutable());
            self::fail('Un refus sans motif doit échouer.');
        } catch (\DomainException) {
        }

        $expense->approve(new \DateTimeImmutable());
        $this->expectException(\DomainException::class);
        $expense->approve(new \DateTimeImmutable());
    }

    public function testAmountIsBounded(): void
    {
        $ride = RideFactory::ride();
        RideFactory::stateMachine()->apply($ride, 'assign', [RideMarkingStore::DRIVER => RideFactory::driver()]);
        RideFactory::stateMachine()->apply($ride, 'start', [RideMarkingStore::AT => new \DateTimeImmutable()]);

        $this->expectException(\DomainException::class);
        $ride->declareExpense(RideExpenseType::Other, Money::fromCents(60_000), null, null, new \DateTimeImmutable());
    }
}

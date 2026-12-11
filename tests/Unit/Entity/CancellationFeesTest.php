<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Booking\RideMarkingStore;
use App\Entity\Invoice;
use App\Entity\RideStatus;
use App\Shared\Money;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class CancellationFeesTest extends TestCase
{
    public function testNoShowIsOnlyPossibleOnceADriverIsAssigned(): void
    {
        $ride = RideFactory::ride(4500);
        $stateMachine = RideFactory::stateMachine();

        self::assertFalse($stateMachine->can($ride, 'no_show'));

        $stateMachine->apply($ride, 'assign', [RideMarkingStore::DRIVER => RideFactory::driver()]);
        $stateMachine->apply($ride, 'no_show', [RideMarkingStore::AT => new \DateTimeImmutable('2026-12-24 09:20'), RideMarkingStore::FEE => Money::fromCents(4500)]);

        self::assertSame(RideStatus::NoShow, $ride->getStatus());
        self::assertTrue($ride->getStatus()->isFinal());
        self::assertTrue($ride->isBillable());
        self::assertSame(4500, $ride->getBillableAmount()->cents);
        self::assertEquals(new \DateTimeImmutable('2026-12-24 09:20'), $ride->getEndedAt());
        self::assertSame('Client absent', $ride->getFeeLabel());
    }

    public function testCancellationWithoutFeeIsNotBillable(): void
    {
        $ride = RideFactory::ride(4500);
        RideFactory::stateMachine()->apply($ride, 'cancel', [RideMarkingStore::AT => new \DateTimeImmutable('2026-12-20 12:00')]);

        self::assertFalse($ride->isBillable());
        self::assertSame(0, $ride->getBillableAmount()->cents);

        $this->expectException(\DomainException::class);
        Invoice::forRide('F-2026-00001', $ride, 10, new \DateTimeImmutable('2026-12-20 12:00'));
    }

    public function testLateCancellationFeeIsInvoicedOnItsOwnLine(): void
    {
        $ride = RideFactory::ride(4500);
        RideFactory::stateMachine()->apply($ride, 'cancel', [RideMarkingStore::AT => new \DateTimeImmutable('2026-12-24 07:00'), RideMarkingStore::FEE => Money::fromCents(2250)]);

        $invoice = Invoice::forRide('F-2026-00001', $ride, 10, new \DateTimeImmutable('2026-12-24 07:00'));

        self::assertSame(2250, $invoice->getTotalIncludingTax()->cents);
        self::assertSame(2045, $invoice->getTotalExcludingTax()->cents);
        self::assertCount(1, $invoice->getLines());
        self::assertStringStartsWith('Frais d\'annulation tardive : course C-000042', $invoice->getLines()[0]['description']);
        self::assertStringContainsString('prix de la course 45,00', $invoice->getLines()[0]['description']);
        self::assertSame($invoice, $ride->getInvoice());
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Invoice;
use App\Entity\PaymentMethod;
use App\Shared\Money;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class RemindersTest extends TestCase
{
    public function testRideReminderIsSentOnceBeforePickup(): void
    {
        $ride = RideFactory::ride();
        $before = new \DateTimeImmutable('2026-12-23 10:00');

        self::assertTrue($ride->needsReminder($before));
        self::assertFalse($ride->needsReminder(new \DateTimeImmutable('2026-12-24 09:30')));

        $ride->markReminderSent($before);
        self::assertFalse($ride->needsReminder($before));
    }

    public function testCancelledRideGetsNoReminder(): void
    {
        $ride = RideFactory::ride();
        $ride->cancel(new \DateTimeImmutable('2026-12-21'));

        self::assertFalse($ride->needsReminder(new \DateTimeImmutable('2026-12-23')));
    }

    public function testInvoiceIsRemindedEveryFifteenDaysAtMostThreeTimes(): void
    {
        $invoice = Invoice::forRide('F-2026-00001', RideFactory::completedRide(), 10, new \DateTimeImmutable('2026-01-01'));

        self::assertFalse($invoice->isDueForReminder(new \DateTimeImmutable('2026-01-15')));

        $invoice->recordReminder(new \DateTimeImmutable('2026-01-16'));
        self::assertFalse($invoice->isDueForReminder(new \DateTimeImmutable('2026-01-30')));
        $invoice->recordReminder(new \DateTimeImmutable('2026-01-31'));
        $invoice->recordReminder(new \DateTimeImmutable('2026-02-15'));

        self::assertSame(3, $invoice->getReminderCount());
        self::assertFalse($invoice->isDueForReminder(new \DateTimeImmutable('2026-06-01')));
    }

    public function testPaidInvoiceIsNotReminded(): void
    {
        $invoice = Invoice::forRide('F-2026-00001', RideFactory::completedRide(2200), 10, new \DateTimeImmutable('2026-01-01'));
        $invoice->recordPayment(Money::fromCents(2200), PaymentMethod::Card, new \DateTimeImmutable('2026-01-02'), null, new \DateTimeImmutable('2026-01-02'));

        self::assertFalse($invoice->isDueForReminder(new \DateTimeImmutable('2026-03-01')));

        $this->expectException(\LogicException::class);
        $invoice->recordReminder(new \DateTimeImmutable('2026-03-01'));
    }
}

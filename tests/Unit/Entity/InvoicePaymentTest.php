<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Billing\InvalidPayment;
use App\Entity\Invoice;
use App\Entity\InvoicePaymentStatus;
use App\Entity\PaymentMethod;
use App\Shared\Money;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class InvoicePaymentTest extends TestCase
{
    private Invoice $invoice;

    protected function setUp(): void
    {
        $this->invoice = Invoice::forRide('F-2026-00001', RideFactory::completedRide(5500), 10, new \DateTimeImmutable('2026-12-24'));
    }

    public function testNewInvoiceIsUnpaid(): void
    {
        self::assertSame(InvoicePaymentStatus::Unpaid, $this->invoice->getPaymentStatus());
        self::assertSame(5500, $this->invoice->getBalance()->cents);
    }

    public function testPartialThenFullPayment(): void
    {
        $this->pay(2000);
        self::assertSame(InvoicePaymentStatus::PartiallyPaid, $this->invoice->getPaymentStatus());
        self::assertSame(3500, $this->invoice->getBalance()->cents);

        $this->pay(3500);
        self::assertSame(InvoicePaymentStatus::Paid, $this->invoice->getPaymentStatus());
        self::assertSame(0, $this->invoice->getBalance()->cents);
        self::assertCount(2, $this->invoice->getPayments());
    }

    public function testOverpaymentIsRejected(): void
    {
        $this->pay(5000);

        $this->expectException(InvalidPayment::class);
        $this->expectExceptionMessage('5,00');

        $this->pay(600);
    }

    public function testZeroPaymentIsRejected(): void
    {
        $this->expectException(InvalidPayment::class);

        $this->pay(0);
    }

    private function pay(int $cents): void
    {
        $this->invoice->recordPayment(
            Money::fromCents($cents),
            PaymentMethod::Card,
            new \DateTimeImmutable('2026-12-24'),
            null,
            new \DateTimeImmutable('2026-12-24 10:00'),
        );
    }
}

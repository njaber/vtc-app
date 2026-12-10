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

final class CreditNoteTest extends TestCase
{
    private Invoice $invoice;

    protected function setUp(): void
    {
        $this->invoice = Invoice::forRide('F-2026-00007', RideFactory::completedRide(5500), 10, new \DateTimeImmutable('2026-12-24'));
    }

    public function testCreditNoteMirrorsTheInvoice(): void
    {
        $creditNote = $this->invoice->cancel('A-2026-00001', 'Course facturée deux fois', new \DateTimeImmutable('2026-12-28'));

        self::assertSame($this->invoice, $creditNote->getInvoice());
        self::assertSame('A-2026-00001', $creditNote->getNumber());
        self::assertSame(5500, $creditNote->getTotalIncludingTax()->cents);
        self::assertSame(5000, $creditNote->getTotalExcludingTax()->cents);
        self::assertSame(500, $creditNote->getVatAmount()->cents);
        self::assertSame('Claire Martin', $creditNote->getBilledName());
        self::assertStringStartsWith('Annulation de la facture F-2026-00007', $creditNote->getDescription());
    }

    public function testCancelledInvoiceIsNoLongerDue(): void
    {
        $this->invoice->cancel('A-2026-00001', 'Geste commercial', new \DateTimeImmutable('2026-12-28'));

        self::assertTrue($this->invoice->isCancelled());
        self::assertSame(InvoicePaymentStatus::Cancelled, $this->invoice->getPaymentStatus());
        self::assertSame(0, $this->invoice->getBalance()->cents);
        self::assertFalse($this->invoice->isDueForReminder(new \DateTimeImmutable('2027-03-01')));

        $this->expectException(InvalidPayment::class);
        $this->invoice->recordPayment(Money::fromCents(100), PaymentMethod::Cash, new \DateTimeImmutable('2026-12-29'), null, new \DateTimeImmutable('2026-12-29'));
    }

    public function testInvoiceCannotBeCancelledTwice(): void
    {
        $this->invoice->cancel('A-2026-00001', 'Erreur', new \DateTimeImmutable('2026-12-28'));

        $this->expectException(\DomainException::class);
        $this->invoice->cancel('A-2026-00002', 'Erreur', new \DateTimeImmutable('2026-12-28'));
    }

    public function testReasonIsRequired(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->invoice->cancel('A-2026-00001', '  ', new \DateTimeImmutable('2026-12-28'));
    }

    public function testPaymentsAreRefundedOnceAfterCancellation(): void
    {
        $payment = $this->invoice->recordPayment(Money::fromCents(2000), PaymentMethod::Cash, new \DateTimeImmutable('2026-12-24'), null, new \DateTimeImmutable('2026-12-24'));
        self::assertSame(0, $this->invoice->getAmountToRefund()->cents);

        $this->invoice->cancel('A-2026-00001', 'Erreur', new \DateTimeImmutable('2026-12-28'));
        self::assertSame(2000, $this->invoice->getAmountToRefund()->cents);

        $payment->refund(new \DateTimeImmutable('2026-12-29'), null);
        self::assertTrue($payment->isRefunded());
        self::assertSame(0, $this->invoice->getAmountToRefund()->cents);

        $this->expectExceptionObject(InvalidPayment::notRefundable($payment));
        $payment->refund(new \DateTimeImmutable('2026-12-30'), null);
    }

    public function testPaymentOfAnActiveInvoiceCannotBeRefunded(): void
    {
        $payment = $this->invoice->recordPayment(Money::fromCents(2000), PaymentMethod::Cash, new \DateTimeImmutable('2026-12-24'), null, new \DateTimeImmutable('2026-12-24'));

        $this->expectException(InvalidPayment::class);
        $payment->refund(new \DateTimeImmutable('2026-12-29'), null);
    }
}

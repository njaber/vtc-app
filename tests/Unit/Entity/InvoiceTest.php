<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Invoice;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class InvoiceTest extends TestCase
{
    public function testSplitsTotalIntoNetAndVat(): void
    {
        $invoice = Invoice::forRide('F-2026-00001', RideFactory::completedRide(2200), 10, new \DateTimeImmutable('2026-12-24'));

        self::assertSame(2200, $invoice->getTotalIncludingTax()->cents);
        self::assertSame(2000, $invoice->getTotalExcludingTax()->cents);
        self::assertSame(200, $invoice->getVatAmount()->cents);
    }

    public function testNetPlusVatAlwaysEqualsTotal(): void
    {
        $invoice = Invoice::forRide('F-2026-00002', RideFactory::completedRide(1499), 10, new \DateTimeImmutable());

        self::assertSame(
            $invoice->getTotalIncludingTax()->cents,
            $invoice->getTotalExcludingTax()->add($invoice->getVatAmount())->cents,
        );
    }

    public function testSnapshotsCustomerAndRide(): void
    {
        $invoice = Invoice::forRide('F-2026-00003', RideFactory::completedRide(), 10, new \DateTimeImmutable());

        self::assertSame('Claire Martin', $invoice->getBilledName());
        self::assertSame('Martin SAS', $invoice->getBilledCompany());
        self::assertStringContainsString('C-000042', $invoice->getDescription());
        self::assertStringContainsString('Gare de Lyon, Paris → Montreuil', $invoice->getDescription());
    }

    public function testRideMustBeCompleted(): void
    {
        $this->expectException(\DomainException::class);

        Invoice::forRide('F-2026-00004', RideFactory::ride(), 10, new \DateTimeImmutable());
    }
}

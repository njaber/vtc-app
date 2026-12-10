<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Invoice;
use App\Entity\PromoCode;
use App\Shared\Money;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class PromoCodeTest extends TestCase
{
    public function testPercentDiscountIsRounded(): void
    {
        $code = self::code(percent: 15);

        self::assertSame(683, $code->discountOn(Money::fromCents(4550))->cents);
        self::assertSame('−15 %', $code->describeDiscount());
    }

    public function testAmountDiscountNeverExceedsThePrice(): void
    {
        $code = self::code(cents: 3000);

        self::assertSame(3000, $code->discountOn(Money::fromCents(4500))->cents);
        self::assertSame(2200, $code->discountOn(Money::fromCents(2200))->cents);
    }

    public function testValidityDatesAreInclusive(): void
    {
        $code = self::code(percent: 10);
        $code->setValidFrom(new \DateTimeImmutable('2026-12-01'));
        $code->setValidUntil(new \DateTimeImmutable('2026-12-31'));

        self::assertFalse($code->isUsableAt(new \DateTimeImmutable('2026-11-30 23:59')));
        self::assertTrue($code->isUsableAt(new \DateTimeImmutable('2026-12-01 00:00')));
        self::assertTrue($code->isUsableAt(new \DateTimeImmutable('2026-12-31 23:59')));
        self::assertFalse($code->isUsableAt(new \DateTimeImmutable('2027-01-01 00:00')));

        $code->setActive(false);
        self::assertFalse($code->isUsableAt(new \DateTimeImmutable('2026-12-15')));
    }

    public function testCodeIsNormalized(): void
    {
        $code = new PromoCode();
        $code->setCode('  bienvenue10 ');

        self::assertSame('BIENVENUE10', $code->getCode());
    }

    public function testRideFreezesTheDiscountAndTheInvoiceShowsIt(): void
    {
        $ride = RideFactory::completedRide(4000, self::code(percent: 25));

        self::assertSame(3000, $ride->getPrice()->cents);
        self::assertSame(4000, $ride->getListPrice()->cents);
        self::assertSame(1000, $ride->getDiscount()->cents);

        $invoice = Invoice::forRide('F-2026-00001', $ride, 10, new \DateTimeImmutable('2026-12-24 10:00'));
        self::assertSame(3000, $invoice->getTotalIncludingTax()->cents);
        self::assertStringContainsString('remise NOEL25', $invoice->getDescription());
    }

    private static function code(?int $percent = null, ?int $cents = null): PromoCode
    {
        $code = new PromoCode();
        $code->setCode('NOEL25');
        $code->setDiscountPercent($percent);
        $code->setDiscountCents($cents);

        return $code;
    }
}

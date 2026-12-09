<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testEurosAreStoredAsRoundedCents(): void
    {
        self::assertSame(2660, Money::euros(5 + 1.8 * 12)->cents);
        self::assertSame(30, Money::euros(0.1 + 0.2)->cents);
    }

    public function testAddAndSubtractReturnNewInstances(): void
    {
        $a = Money::fromCents(1000);
        $b = Money::fromCents(250);

        self::assertSame(1250, $a->add($b)->cents);
        self::assertSame(750, $a->subtract($b)->cents);
        self::assertSame(1000, $a->cents);
    }

    public function testNegativeAmountIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Money::fromCents(100)->subtract(Money::fromCents(200));
    }

    public function testFormatUsesFrenchConventions(): void
    {
        self::assertSame("1\u{202F}234,50 €", Money::fromCents(123450)->format());
        self::assertSame('0,00 €', Money::zero()->format());
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing;

use App\Pricing\FrenchPublicHolidays;
use App\Pricing\PriceCalculator;
use App\Pricing\TimeSurcharge;
use App\Pricing\TimeSurchargePricing;
use App\Pricing\TimeSurcharges;
use App\Pricing\Trip;
use App\Shared\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimeSurchargesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?TimeSurcharge}>
     */
    public static function pickups(): iterable
    {
        yield 'mardi 10 h' => ['2026-12-15 10:00', null];
        yield 'mardi 8 h' => ['2026-12-15 08:00', TimeSurcharge::Peak];
        yield 'mardi 9 h 30' => ['2026-12-15 09:30', null];
        yield 'mardi 18 h' => ['2026-12-15 18:00', TimeSurcharge::Peak];
        yield 'mardi 21 h' => ['2026-12-15 21:00', TimeSurcharge::Night];
        yield 'mercredi 5 h 59' => ['2026-12-16 05:59', TimeSurcharge::Night];
        yield 'mercredi 6 h' => ['2026-12-16 06:00', null];
        yield 'samedi 8 h' => ['2026-12-19 08:00', null];
        yield 'dimanche 15 h' => ['2026-12-20 15:00', TimeSurcharge::Holiday];
        yield 'dimanche 23 h : la nuit l\'emporte' => ['2026-12-20 23:00', TimeSurcharge::Night];
        yield 'Noël un vendredi à 8 h : férié, pas de pointe' => ['2026-12-25 08:00', TimeSurcharge::Holiday];
        yield 'lundi de Pâques' => ['2027-03-29 12:00', TimeSurcharge::Holiday];
    }

    #[DataProvider('pickups')]
    public function testHighestApplicableSurcharge(string $pickupAt, ?TimeSurcharge $expected): void
    {
        self::assertSame($expected, self::rules()->at(new \DateTimeImmutable($pickupAt))?->kind);
    }

    public function testDisabledSurchargeIsSkipped(): void
    {
        $rules = new TimeSurcharges(night: 0, holiday: 15, peak: 10);

        self::assertSame(TimeSurcharge::Holiday, $rules->at(new \DateTimeImmutable('2026-12-20 23:00'))?->kind);
        self::assertNull($rules->at(new \DateTimeImmutable('2026-12-15 23:00')));
    }

    public function testEasterBasedHolidays(): void
    {
        self::assertSame('2027-03-28', FrenchPublicHolidays::easterSunday(2027)->format('Y-m-d'));
        self::assertSame('2026-04-05', FrenchPublicHolidays::easterSunday(2026)->format('Y-m-d'));
        self::assertTrue(FrenchPublicHolidays::isHoliday(new \DateTimeImmutable('2026-05-14')));
        self::assertTrue(FrenchPublicHolidays::isHoliday(new \DateTimeImmutable('2026-05-25')));
        self::assertFalse(FrenchPublicHolidays::isHoliday(new \DateTimeImmutable('2026-05-26')));
    }

    public function testDecoratorRaisesThePriceExceptForAirportFlatRates(): void
    {
        $inner = new class implements PriceCalculator {
            public function priceFor(Trip $trip): Money
            {
                return Money::fromCents(5000);
            }
        };
        $pricing = new TimeSurchargePricing($inner, self::rules());
        $night = new \DateTimeImmutable('2026-12-15 22:30');

        self::assertSame(6000, $pricing->priceFor(new Trip(10, pickupAt: $night))->cents);
        self::assertSame(5000, $pricing->priceFor(new Trip(10, toAirport: true, pickupAt: $night))->cents);
        self::assertSame(5000, $pricing->priceFor(new Trip(10))->cents);
    }

    private static function rules(): TimeSurcharges
    {
        return new TimeSurcharges(night: 20, holiday: 15, peak: 10);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing;

use App\Entity\VehicleCategory;
use App\Pricing\Policy\AirportFlatPricing;
use App\Pricing\Policy\DistancePricing;
use App\Pricing\PricingResolver;
use App\Pricing\Trip;
use App\Pricing\VehicleCategoryPricing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VehicleCategoryPricingTest extends TestCase
{
    /**
     * @return iterable<string, array{Trip, int}>
     */
    public static function trips(): iterable
    {
        yield 'berline au tarif de base' => [new Trip(12), 2660];
        yield 'berline affaires +40 %' => [new Trip(12, category: VehicleCategory::Business), 3724];
        yield 'van +30 %' => [new Trip(12, category: VehicleCategory::Van), 3458];
        yield 'la majoration s\'applique aussi au forfait aéroport' => [new Trip(30, toAirport: true, category: VehicleCategory::Van), 7150];
    }

    #[DataProvider('trips')]
    public function testSurchargeAppliesOnTopOfAnyPolicy(Trip $trip, int $expectedCents): void
    {
        $calculator = new VehicleCategoryPricing(
            new PricingResolver([new AirportFlatPricing(flatPrice: 55), new DistancePricing(pricePerKm: 1.8, pickupFee: 5, minimumFare: 15)]),
            businessSurcharge: 40,
            vanSurcharge: 30,
        );

        self::assertSame($expectedCents, $calculator->priceFor($trip)->cents);
    }
}

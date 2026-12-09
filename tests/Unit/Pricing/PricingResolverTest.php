<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing;

use App\Pricing\Policy\AirportFlatPricing;
use App\Pricing\Policy\DistancePricing;
use App\Pricing\PricingResolver;
use App\Pricing\Trip;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PricingResolverTest extends TestCase
{
    private PricingResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new PricingResolver([
            new AirportFlatPricing(flatPrice: 55),
            new DistancePricing(pricePerKm: 1.8, pickupFee: 5, minimumFare: 15),
        ]);
    }

    /**
     * @return iterable<string, array{Trip, int}>
     */
    public static function trips(): iterable
    {
        yield 'distance' => [new Trip(12), 2660];
        yield 'minimum fare' => [new Trip(2), 1500];
        yield 'airport flat price ignores distance' => [new Trip(80, toAirport: true), 5500];
    }

    #[DataProvider('trips')]
    public function testPriceFor(Trip $trip, int $expectedCents): void
    {
        self::assertSame($expectedCents, $this->resolver->priceFor($trip)->cents);
    }

    public function testFailsWhenNoPolicyApplies(): void
    {
        $this->expectException(\LogicException::class);

        (new PricingResolver([new AirportFlatPricing(55)]))->priceFor(new Trip(10));
    }

    public function testTripRejectsNonPositiveDistance(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Trip(0);
    }
}

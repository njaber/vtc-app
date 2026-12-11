<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing;

use App\Booking\RideMarkingStore;
use App\Entity\Invoice;
use App\Entity\Ride;
use App\Pricing\Policy\AirportFlatPricing;
use App\Pricing\Policy\DistancePricing;
use App\Pricing\PricingResolver;
use App\Pricing\StopFeePricing;
use App\Pricing\Trip;
use App\Pricing\WaitingCharges;
use App\Shared\Money;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class StopsAndWaitingTest extends TestCase
{
    public function testEachStopAddsAFixedFee(): void
    {
        $calculator = new StopFeePricing(new PricingResolver([new AirportFlatPricing(flatPrice: 55), new DistancePricing(pricePerKm: 1.8, pickupFee: 5, minimumFare: 15)]), stopFee: 8);

        self::assertSame(2660, $calculator->priceFor(new Trip(12))->cents);
        self::assertSame(4260, $calculator->priceFor(new Trip(12, stops: 2))->cents);
        self::assertSame(6300, $calculator->priceFor(new Trip(30, toAirport: true, stops: 1))->cents);
    }

    public function testTooManyStops(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Trip(12, stops: Trip::MAX_STOPS + 1);
    }

    public function testWaitingIsBilledPerMinuteAfterTheFreeAllowance(): void
    {
        $charges = new WaitingCharges(pricePerMinute: 0.5, freeMinutes: 5);

        self::assertNull($charges->for(0));
        $short = $charges->for(4);
        $long = $charges->for(17);
        self::assertNotNull($short);
        self::assertNotNull($long);
        self::assertSame([0, 'Attente 4 min (dont 4 offertes)'], [$short->charge->cents, $short->label()]);
        self::assertSame([600, 'Attente 17 min (dont 5 offertes)'], [$long->charge->cents, $long->label()]);

        $this->expectException(\InvalidArgumentException::class);
        $charges->for(WaitingCharges::MAX_MINUTES + 1);
    }

    public function testWaitingIsAddedToTheRidePriceAndInvoicedOnItsOwnLine(): void
    {
        $ride = new Ride(
            customer: RideFactory::customer(),
            pickupAddress: 'Gare de Lyon, Paris',
            dropoffAddress: 'Montreuil',
            pickupAt: new \DateTimeImmutable('2026-12-24 09:00'),
            trip: new Trip(12, stops: 2),
            price: Money::fromCents(4260),
            bookedAt: new \DateTimeImmutable('2026-12-20'),
            stops: ['Bastille', 'Nation'],
        );
        new \ReflectionProperty(Ride::class, 'id')->setValue($ride, 7);
        $stateMachine = RideFactory::stateMachine();
        $stateMachine->apply($ride, 'assign', [RideMarkingStore::DRIVER => RideFactory::driver()]);
        $stateMachine->apply($ride, 'start', [RideMarkingStore::AT => new \DateTimeImmutable('2026-12-24 09:05')]);
        $stateMachine->apply($ride, 'complete', [
            RideMarkingStore::AT => new \DateTimeImmutable('2026-12-24 10:00'),
            RideMarkingStore::WAITING => new WaitingCharges(0.5, 5)->for(17),
        ]);

        self::assertSame(4860, $ride->getPrice()->cents);
        self::assertSame(4260, $ride->getFare()->cents);
        self::assertSame(4260, $ride->getListPrice()->cents);

        $invoice = Invoice::forRide('F-2026-00001', $ride, 10, new \DateTimeImmutable('2026-12-24 10:00'));
        $lines = $invoice->getLines();

        self::assertCount(2, $lines);
        self::assertStringContainsString('via Bastille, Nation', $lines[0]['description']);
        self::assertSame(4260, $lines[0]['amount']->cents);
        self::assertSame(['C-000007', 'Attente 17 min (dont 5 offertes)', 600], [$lines[1]['reference'], $lines[1]['description'], $lines[1]['amount']->cents]);
        self::assertSame(4860, $invoice->getTotalIncludingTax()->cents);
    }

    public function testStopsMustMatchTheTrip(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Ride(RideFactory::customer(), 'A', 'B', new \DateTimeImmutable('2026-12-24'), new Trip(12), Money::fromCents(2660), new \DateTimeImmutable('2026-12-20'), stops: ['Bastille']);
    }
}

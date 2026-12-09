<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\Ride;
use App\Pricing\Trip;
use App\Shared\Money;

final class RideFactory
{
    public static function customer(): Customer
    {
        $customer = new Customer();
        $customer->setFirstName('Claire');
        $customer->setLastName('Martin');
        $customer->setEmail('claire@example.com');
        $customer->setPhone('0612345678');
        $customer->setCompany('Martin SAS');

        return $customer;
    }

    public static function driver(bool $active = true, string $lastName = 'Robert'): Driver
    {
        $driver = new Driver();
        $driver->setFirstName('Nicolas');
        $driver->setLastName($lastName);
        $driver->setActive($active);

        return $driver;
    }

    public static function ride(int $priceCents = 2200, string $pickupAt = '2026-12-24 09:00'): Ride
    {
        $ride = new Ride(
            customer: self::customer(),
            pickupAddress: 'Gare de Lyon, Paris',
            dropoffAddress: 'Montreuil',
            pickupAt: new \DateTimeImmutable($pickupAt),
            trip: new Trip(8.5),
            price: Money::fromCents($priceCents),
            bookedAt: new \DateTimeImmutable('2026-12-20 10:00'),
        );

        new \ReflectionProperty(Ride::class, 'id')->setValue($ride, 42);

        return $ride;
    }

    public static function completedRide(int $priceCents = 2200): Ride
    {
        $ride = self::ride($priceCents);
        $ride->assign(self::driver());
        $ride->start(new \DateTimeImmutable('2026-12-24 09:05'));
        $ride->complete(new \DateTimeImmutable('2026-12-24 09:30'));

        return $ride;
    }
}

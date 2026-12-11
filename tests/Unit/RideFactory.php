<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Booking\RideMarkingStore;
use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\DriverDocument;
use App\Entity\DriverDocumentType;
use App\Entity\PromoCode;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Entity\Vehicle;
use App\Entity\VehicleCategory;
use App\Pricing\Trip;
use App\Shared\Money;
use Symfony\Component\Workflow\Definition;
use Symfony\Component\Workflow\StateMachine;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Yaml\Yaml;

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

    public static function driver(bool $active = true, string $lastName = 'Robert', VehicleCategory $category = VehicleCategory::Standard): Driver
    {
        $vehicle = new Vehicle();
        $vehicle->setModel('Toyota Prius+');
        $vehicle->setLicensePlate('AB-123-CD');
        $vehicle->setCategory($category);

        $driver = new Driver();
        $driver->setVehicle($vehicle);
        $driver->setFirstName('Nicolas');
        $driver->setLastName($lastName);
        $driver->setActive($active);
        foreach (DriverDocumentType::cases() as $type) {
            new DriverDocument($driver, $type, new \DateTimeImmutable('2030-12-31'), null, new \DateTimeImmutable('2026-01-01'));
        }

        return $driver;
    }

    public static function ride(int $priceCents = 2200, string $pickupAt = '2026-12-24 09:00', VehicleCategory $category = VehicleCategory::Standard, ?PromoCode $promoCode = null): Ride
    {
        $ride = new Ride(
            customer: self::customer(),
            pickupAddress: 'Gare de Lyon, Paris',
            dropoffAddress: 'Montreuil',
            pickupAt: new \DateTimeImmutable($pickupAt),
            trip: new Trip(8.5, category: $category),
            price: Money::fromCents($priceCents),
            bookedAt: new \DateTimeImmutable('2026-12-20 10:00'),
            promoCode: $promoCode,
        );

        new \ReflectionProperty(Ride::class, 'id')->setValue($ride, 42);

        return $ride;
    }

    public static function completedRide(int $priceCents = 2200, ?PromoCode $promoCode = null): Ride
    {
        $ride = self::ride($priceCents, promoCode: $promoCode);
        $stateMachine = self::stateMachine();
        $stateMachine->apply($ride, 'assign', [RideMarkingStore::DRIVER => self::driver()]);
        $stateMachine->apply($ride, 'start', [RideMarkingStore::AT => new \DateTimeImmutable('2026-12-24 09:05')]);
        $stateMachine->apply($ride, 'complete', [RideMarkingStore::AT => new \DateTimeImmutable('2026-12-24 09:30')]);

        return $ride;
    }

    public static function stateMachine(): StateMachine
    {
        /** @var array{framework: array{workflows: array{ride: array{initial_marking: \BackedEnum, places: string, transitions: array<string, array{from: \BackedEnum|list<\BackedEnum>, to: \BackedEnum}>}}}} $config */
        $config = Yaml::parseFile(__DIR__.'/../../config/packages/workflow.yaml', Yaml::PARSE_CONSTANT);
        $ride = $config['framework']['workflows']['ride'];

        $transitions = [];
        foreach ($ride['transitions'] as $name => $transition) {
            foreach (\is_array($transition['from']) ? $transition['from'] : [$transition['from']] as $from) {
                $transitions[] = new Transition($name, (string) $from->value, (string) $transition['to']->value);
            }
        }

        $places = array_map(static fn (RideStatus $status) => $status->value, RideStatus::cases());

        return new StateMachine(new Definition($places, $transitions, (string) $ride['initial_marking']->value), new RideMarkingStore(), name: 'ride');
    }
}

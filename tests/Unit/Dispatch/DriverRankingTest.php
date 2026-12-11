<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dispatch;

use App\Booking\RideMarkingStore;
use App\Dispatch\DriverCandidate;
use App\Dispatch\DriverRanking;
use App\Entity\Driver;
use App\Entity\DriverDocumentType;
use App\Entity\DriverUnavailability;
use App\Entity\Ride;
use App\Entity\VehicleCategory;
use App\Pricing\Trip;
use App\Shared\Money;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class DriverRankingTest extends TestCase
{
    public function testFreeDriverComesFirstAndBusyOneIsExcluded(): void
    {
        $ride = self::ride('14:00', 'Gare de Lyon, Paris', 'Orly');
        $free = RideFactory::driver(lastName: 'Libre');
        $loaded = RideFactory::driver(lastName: 'Chargé');
        $busy = RideFactory::driver(lastName: 'Occupé');

        $suggestions = DriverRanking::rank($ride, [
            new DriverCandidate($loaded, [self::assigned('08:00', $loaded), self::assigned('10:30', $loaded)], null),
            new DriverCandidate($busy, [self::assigned('13:00', $busy)], 5.0),
            new DriverCandidate($free, [], null),
        ]);

        self::assertSame(['Libre', 'Chargé'], array_map(static fn ($s) => $s->driver->getLastName(), $suggestions));
        self::assertSame(100, $suggestions[0]->score);
        self::assertSame(70, $suggestions[1]->score);
        self::assertSame('2 autres courses ce jour-là', $suggestions[1]->reasons[0]);
    }

    public function testBeingAlreadyInTheAreaAndTheRatingCount(): void
    {
        $ride = self::ride('14:00', '3 rue de la Paix, 75002 Paris', 'Orly');
        $nearby = RideFactory::driver(lastName: 'Proche');
        $elsewhere = RideFactory::driver(lastName: 'Loin');
        $wellRated = RideFactory::driver(lastName: 'Étoilé');

        $suggestions = DriverRanking::rank($ride, [
            new DriverCandidate($elsewhere, [self::assigned('11:00', $elsewhere, 'Paris', '1 parvis de La Défense, 92800 Puteaux')], 4.0),
            new DriverCandidate($nearby, [self::assigned('11:00', $nearby, 'La Défense', 'Gare du Nord, 75010 Paris')], 4.0),
            new DriverCandidate($wellRated, [], 4.9),
        ]);

        self::assertSame(['Étoilé', 'Proche', 'Loin'], array_map(static fn ($s) => $s->driver->getLastName(), $suggestions));
        self::assertSame([109, 100, 85], array_map(static fn ($s) => $s->score, $suggestions));
        self::assertSame('Note 4,9 / 5', $suggestions[0]->reasons[1]);
        self::assertSame('Déjà à Paris après sa course de 11:00', $suggestions[1]->reasons[2]);
    }

    public function testWrongCategoryOrInactiveDriversAreLeftOut(): void
    {
        $ride = self::ride('14:00', 'Paris', 'Orly');

        self::assertSame([], DriverRanking::rank($ride, [
            new DriverCandidate(RideFactory::driver(category: VehicleCategory::Van), [], null),
            new DriverCandidate(RideFactory::driver(active: false), [], null),
        ]));
    }

    public function testAbsentDriversAndDriversWithExpiredDocumentsAreLeftOut(): void
    {
        $ride = self::ride('14:00', 'Paris', 'Orly');
        $onLeave = RideFactory::driver(lastName: 'Congé');
        $backAtThree = RideFactory::driver(lastName: 'Retour');
        $expired = RideFactory::driver(lastName: 'Périmé');
        $expired->getDocument(DriverDocumentType::DrivingLicence)?->renew(new \DateTimeImmutable('2026-12-01'), null, new \DateTimeImmutable('2026-01-01'));

        $suggestions = DriverRanking::rank($ride, [
            new DriverCandidate($onLeave, [], null, [new DriverUnavailability($onLeave, new \DateTimeImmutable('2026-12-24 15:00'), new \DateTimeImmutable('2026-12-26'), null, new \DateTimeImmutable())]),
            new DriverCandidate($backAtThree, [], null, [new DriverUnavailability($backAtThree, new \DateTimeImmutable('2026-12-24 08:00'), new \DateTimeImmutable('2026-12-24 14:00'), null, new \DateTimeImmutable())]),
            new DriverCandidate($expired, [], null),
        ]);

        self::assertSame(['Retour'], array_map(static fn ($s) => $s->driver->getLastName(), $suggestions));
    }

    public function testAreaIsTheLocalityWithoutPostcode(): void
    {
        self::assertSame('puteaux', DriverRanking::area('1 parvis de La Défense, 92800 Puteaux'));
        self::assertSame('montreuil', DriverRanking::area('Montreuil'));
    }

    private static function ride(string $time, string $from, string $to): Ride
    {
        return new Ride(
            customer: RideFactory::customer(),
            pickupAddress: $from,
            dropoffAddress: $to,
            pickupAt: new \DateTimeImmutable('2026-12-24 '.$time),
            trip: new Trip(10),
            price: Money::fromCents(3000),
            bookedAt: new \DateTimeImmutable('2026-12-20'),
        );
    }

    private static function assigned(string $time, Driver $driver, string $from = 'Paris', string $to = 'Montreuil'): Ride
    {
        $ride = self::ride($time, $from, $to);
        RideFactory::stateMachine()->apply($ride, 'assign', [RideMarkingStore::DRIVER => $driver]);

        return $ride;
    }
}

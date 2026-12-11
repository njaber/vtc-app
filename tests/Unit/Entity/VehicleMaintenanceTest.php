<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Booking\InvalidRideTransition;
use App\Dispatch\DriverCandidate;
use App\Dispatch\DriverRanking;
use App\Entity\MaintenanceItem;
use App\Entity\MaintenanceStatus;
use App\Entity\MaintenanceType;
use App\Entity\Vehicle;
use App\Shared\Money;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class VehicleMaintenanceTest extends TestCase
{
    public function testStatusFollowsTheDateOrTheMileage(): void
    {
        $vehicle = new Vehicle();
        $vehicle->setMileageKm(59_200);
        $byDate = $vehicle->scheduleMaintenance(MaintenanceType::Service, new \DateTimeImmutable('2027-03-01'), null);
        $byMileage = $vehicle->scheduleMaintenance(MaintenanceType::OilChange, null, 60_000);
        $now = new \DateTimeImmutable('2026-12-24 10:00');

        self::assertSame(MaintenanceStatus::Planned, $byDate->statusOn($now));
        self::assertSame(MaintenanceStatus::DueSoon, $byDate->statusOn(new \DateTimeImmutable('2027-02-01')));
        self::assertSame(MaintenanceStatus::Planned, $byDate->statusOn(new \DateTimeImmutable('2027-01-15')));
        self::assertSame(MaintenanceStatus::DueSoon, $byMileage->statusOn($now));
        self::assertSame(MaintenanceStatus::DueSoon, $vehicle->maintenanceStatusOn($now));

        $vehicle->recordMileage(60_100);
        self::assertSame(MaintenanceStatus::Overdue, $byMileage->statusOn($now));
        self::assertTrue($byMileage->needsAlert($now));
        self::assertSame('le 01/03/2027', $byDate->describeDue());
        self::assertSame('à 60 000 km', $byMileage->describeDue());
    }

    public function testCompletingSchedulesTheNextOccurrence(): void
    {
        $vehicle = new Vehicle();
        $item = $vehicle->scheduleMaintenance(MaintenanceType::OilChange, new \DateTimeImmutable('2026-12-01'), 60_000);
        $item->complete(new \DateTimeImmutable('2026-12-10 15:00'), 59_800, Money::fromCents(18_900));

        $next = $item->next() ?? self::fail('Une vidange se répète.');
        self::assertEquals(new \DateTimeImmutable('2027-12-10'), $next->getDueOn());
        self::assertSame(74_800, $next->getDueKm());
        self::assertSame(MaintenanceStatus::Done, $item->statusOn(new \DateTimeImmutable()));
        self::assertNull(new MaintenanceItem($vehicle, MaintenanceType::Other, new \DateTimeImmutable('2027-01-01'), null)->next());

        $this->expectException(\DomainException::class);
        $item->complete(new \DateTimeImmutable('2026-12-11'), null, null);
    }

    public function testAnItemNeedsADueDateOrMileage(): void
    {
        $this->expectException(\DomainException::class);

        new Vehicle()->scheduleMaintenance(MaintenanceType::Tyres, null, null);
    }

    public function testMileageCannotGoBackwards(): void
    {
        $vehicle = new Vehicle();
        $vehicle->recordMileage(10_000);

        $this->expectException(\DomainException::class);
        $vehicle->recordMileage(9_000);
    }

    public function testOverdueInspectionOrImmobilisationBlocksAssignment(): void
    {
        $driver = RideFactory::driver();
        $vehicle = $driver->getVehicle() ?? self::fail();
        $vehicle->scheduleMaintenance(MaintenanceType::TechnicalInspection, new \DateTimeImmutable('2026-12-23'), null);
        $vehicle->scheduleMaintenance(MaintenanceType::OilChange, new \DateTimeImmutable('2026-11-01'), null);
        $ride = RideFactory::ride(pickupAt: '2026-12-24 09:00');

        self::assertSame(['contrôle technique dépassé (échéance le 23/12/2026)'], $vehicle->serviceIssuesOn($ride->getPickupAt()));
        self::assertSame([], DriverRanking::rank($ride, [new DriverCandidate($driver, [], null)]));

        try {
            $ride->assign($driver);
            self::fail('Un contrôle technique dépassé doit bloquer l\'affectation.');
        } catch (InvalidRideTransition $e) {
            self::assertStringContainsString('contrôle technique dépassé', $e->getMessage());
        }

        $earlier = RideFactory::ride(pickupAt: '2026-12-23 18:00');
        self::assertSame([], $vehicle->serviceIssuesOn($earlier->getPickupAt()));

        $vehicle->putOutOfService('Pare-brise fissuré', new \DateTimeImmutable('2026-12-20'));
        self::assertSame(['véhicule immobilisé (Pare-brise fissuré)'], $vehicle->serviceIssuesOn($earlier->getPickupAt()));

        $vehicle->returnToService();
        self::assertFalse($vehicle->isOutOfService());
        $earlier->assign($driver);
        self::assertSame($vehicle, $earlier->getVehicle());
    }
}

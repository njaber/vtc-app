<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Booking\InvalidRideTransition;
use App\Entity\VehicleCategory;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class VehicleAssignmentTest extends TestCase
{
    public function testAssignmentRecordsTheDriversVehicle(): void
    {
        $ride = RideFactory::ride(category: VehicleCategory::Van);
        $driver = RideFactory::driver(category: VehicleCategory::Van);

        $ride->assign($driver);

        self::assertSame($driver->getVehicle(), $ride->getVehicle());
        self::assertSame(VehicleCategory::Van, $ride->getVehicleCategory());
    }

    public function testDriverWithoutVehicleCannotBeAssigned(): void
    {
        $driver = RideFactory::driver();
        $driver->setVehicle(null);

        $this->expectExceptionObject(InvalidRideTransition::driverWithoutVehicle());

        RideFactory::ride()->assign($driver);
    }

    public function testVehicleMustMatchTheBookedCategory(): void
    {
        $this->expectExceptionObject(InvalidRideTransition::vehicleMismatch(VehicleCategory::Business));

        RideFactory::ride(category: VehicleCategory::Business)->assign(RideFactory::driver(category: VehicleCategory::Standard));
    }

    public function testVanSeatsSevenPassengers(): void
    {
        self::assertSame(4, VehicleCategory::Standard->seats());
        self::assertSame(7, VehicleCategory::Van->seats());
        self::assertSame(7, VehicleCategory::maxSeats());
    }
}

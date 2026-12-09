<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Booking\InvalidRideTransition;
use App\Entity\RideStatus;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class RideTest extends TestCase
{
    public function testNewRideIsBooked(): void
    {
        $ride = RideFactory::ride();

        self::assertSame(RideStatus::Booked, $ride->getStatus());
        self::assertNull($ride->getDriver());
        self::assertSame(8.5, $ride->getDistanceKm());
        self::assertSame('C-000042', $ride->getReference());
    }

    public function testFullLifecycle(): void
    {
        $ride = RideFactory::ride();
        $driver = RideFactory::driver();

        $ride->assign($driver);
        self::assertSame(RideStatus::Assigned, $ride->getStatus());
        self::assertSame($driver, $ride->getDriver());

        $ride->start(new \DateTimeImmutable('2026-12-24 09:05'));
        self::assertSame(RideStatus::InProgress, $ride->getStatus());

        $ride->complete(new \DateTimeImmutable('2026-12-24 09:30'));
        self::assertSame(RideStatus::Completed, $ride->getStatus());
        self::assertEquals(new \DateTimeImmutable('2026-12-24 09:30'), $ride->getCompletedAt());
    }

    public function testDriverCanBeReplacedBeforeStart(): void
    {
        $ride = RideFactory::ride();
        $ride->assign(RideFactory::driver());
        $other = RideFactory::driver();

        $ride->assign($other);

        self::assertSame($other, $ride->getDriver());
    }

    public function testCannotStartWithoutDriver(): void
    {
        $this->expectException(InvalidRideTransition::class);

        RideFactory::ride()->start(new \DateTimeImmutable());
    }

    public function testCannotAssignInactiveDriver(): void
    {
        $this->expectException(InvalidRideTransition::class);

        RideFactory::ride()->assign(RideFactory::driver(active: false));
    }

    public function testCannotCancelCompletedRide(): void
    {
        $this->expectException(InvalidRideTransition::class);

        RideFactory::completedRide()->cancel(new \DateTimeImmutable());
    }

    public function testCannotAssignCancelledRide(): void
    {
        $ride = RideFactory::ride();
        $ride->cancel(new \DateTimeImmutable());

        $this->expectException(InvalidRideTransition::class);

        $ride->assign(RideFactory::driver());
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payroll;

use App\Entity\DriverStatement;
use App\Payroll\DriverEarnings;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class DriverEarningsTest extends TestCase
{
    public function testCommissionIsTakenOnTheNetAmount(): void
    {
        $earnings = DriverEarnings::of([RideFactory::completedRide(4400), RideFactory::completedRide(2200)], 20, 10);

        self::assertSame(2, $earnings->rideCount());
        self::assertSame(6600, $earnings->gross->cents);
        self::assertSame(6000, $earnings->net->cents);
        self::assertSame(1200, $earnings->commission->cents);
        self::assertSame(4800, $earnings->earnings->cents);
        self::assertSame(3200, $earnings->lines[0]->earnings->cents);
    }

    public function testRideMustBeCompleted(): void
    {
        $this->expectException(\DomainException::class);

        DriverEarnings::of([RideFactory::ride()], 20, 10);
    }

    public function testStatementFreezesTheFiguresOfAWholeMonth(): void
    {
        $ride = RideFactory::completedRide(4400);
        $driver = $ride->getDriver() ?? self::fail();
        $statement = new DriverStatement('R-2027-00001', $driver, new \DateTimeImmutable('2026-12-01'), DriverEarnings::of([$ride], 20, 10), new \DateTimeImmutable('2027-01-01 07:00'));

        self::assertSame('décembre 2026', $statement->getMonthLabel());
        self::assertSame('Nicolas Robert', $statement->getDriverName());
        self::assertSame(3200, $statement->getEarnings()->cents);
        self::assertSame('C-000042', $statement->getLines()[0]['reference']);
        self::assertSame(800, $statement->getLines()[0]['commission']->cents);

        $this->expectException(\InvalidArgumentException::class);
        new DriverStatement('R-2027-00002', $driver, new \DateTimeImmutable('2026-12-15'), DriverEarnings::of([$ride], 20, 10), new \DateTimeImmutable('2027-01-01'));
    }

    public function testNoStatementWithoutRides(): void
    {
        $this->expectException(\DomainException::class);

        new DriverStatement('R-2027-00001', RideFactory::driver(), new \DateTimeImmutable('2026-12-01'), DriverEarnings::of([], 20, 10), new \DateTimeImmutable('2027-01-01'));
    }
}

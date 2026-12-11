<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payroll;

use App\Booking\RideMarkingStore;
use App\Entity\DriverStatement;
use App\Entity\RideExpenseType;
use App\Entity\Tip;
use App\Payroll\DriverEarnings;
use App\Shared\Money;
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

    public function testFeesExpensesAndTipsAreOnTheStatement(): void
    {
        $noShow = RideFactory::ride(4400);
        $stateMachine = RideFactory::stateMachine();
        $stateMachine->apply($noShow, 'assign', [RideMarkingStore::DRIVER => RideFactory::driver()]);
        $stateMachine->apply($noShow, 'no_show', [RideMarkingStore::AT => new \DateTimeImmutable('2026-12-24 09:20'), RideMarkingStore::FEE => Money::fromCents(2200)]);

        $completed = RideFactory::completedRide(4400);
        $completed->declareExpense(RideExpenseType::Toll, Money::fromCents(560), null, null, new \DateTimeImmutable('2026-12-24 09:40'))->approve(new \DateTimeImmutable('2026-12-24 10:00'));
        $completed->declareExpense(RideExpenseType::Parking, Money::fromCents(900), null, null, new \DateTimeImmutable('2026-12-24 09:41'));
        $tip = new Tip($completed, Money::fromCents(500), 'pi_tip', new \DateTimeImmutable('2026-12-24 20:00'));

        $earnings = DriverEarnings::of([$noShow, $completed], 20, 10, [$tip]);

        self::assertSame(6600, $earnings->gross->cents);
        self::assertSame(4800, $earnings->earnings->cents);
        self::assertSame(560, $earnings->expenses->cents);
        self::assertSame(500, $earnings->tipsTotal->cents);
        self::assertSame(5860, $earnings->totalDue()->cents);
        self::assertStringStartsWith('Client absent : ', $earnings->lines[0]->route);

        $statement = new DriverStatement('R-2027-00001', $completed->getDriver() ?? self::fail(), new \DateTimeImmutable('2026-12-01'), $earnings, new \DateTimeImmutable('2027-01-01 07:00'));
        self::assertSame(5860, $statement->getTotalDue()->cents);
        self::assertSame(560, $statement->getLines()[1]['expenses']->cents);
        self::assertSame('C-000042', $statement->getTips()[0]['reference']);
    }

    public function testTipsAloneMakeAStatement(): void
    {
        $tip = new Tip(RideFactory::completedRide(), Money::fromCents(300), 'pi_tip', new \DateTimeImmutable('2027-01-02'));
        $earnings = DriverEarnings::of([], 20, 10, [$tip]);

        self::assertFalse($earnings->isEmpty());
        self::assertSame(0, $earnings->rideCount());
        self::assertSame(300, $earnings->totalDue()->cents);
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

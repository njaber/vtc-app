<?php

declare(strict_types=1);

namespace App\Tests\Unit\Planning;

use App\Entity\DriverUnavailability;
use App\Planning\WeekPlanning;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class WeekPlanningTest extends TestCase
{
    public function testWeekStartsOnMonday(): void
    {
        $planning = WeekPlanning::build(new \DateTimeImmutable('2026-12-13 22:00'), [], []);

        self::assertSame('2026-12-07 00:00', $planning->monday->format('Y-m-d H:i'));
        self::assertSame('2026-12-13', $planning->days[6]->format('Y-m-d'));
        self::assertSame('2026-W49', $planning->previousWeek());
        self::assertSame('2026-W51', $planning->nextWeek());
    }

    public function testWeekNumberAcrossYearBoundary(): void
    {
        $planning = WeekPlanning::build(new \DateTimeImmutable('2026-12-30'), [], []);

        self::assertSame('2026-12-28', $planning->monday->format('Y-m-d'));
        self::assertSame('2027-W01', $planning->nextWeek());
    }

    public function testRidesArePlacedByDriverAndDay(): void
    {
        $robert = RideFactory::driver(lastName: 'Robert');
        $diallo = RideFactory::driver(lastName: 'Diallo');
        $assigned = RideFactory::ride(pickupAt: '2026-12-24 09:00');
        $assigned->assign($diallo);
        $unassigned = RideFactory::ride(pickupAt: '2026-12-26 18:00');

        $planning = WeekPlanning::build(new \DateTimeImmutable('2026-12-22'), [$robert, $diallo], [$assigned, $unassigned]);

        self::assertCount(3, $planning->rows);
        [$toAssign, $robertRow, $dialloRow] = $planning->rows;

        self::assertNull($toAssign->driver);
        self::assertSame([$unassigned], $toAssign->ridesOn(new \DateTimeImmutable('2026-12-26')));
        self::assertSame(0, $robertRow->rideCount());
        self::assertSame([$assigned], $dialloRow->ridesOn(new \DateTimeImmutable('2026-12-24')));
        self::assertSame([], $dialloRow->ridesOn(new \DateTimeImmutable('2026-12-25')));
        self::assertSame(2, $planning->rideCount());
    }

    public function testInactiveDriverIsShownOnlyWithRides(): void
    {
        $inactive = RideFactory::driver(active: false);

        $planning = WeekPlanning::build(new \DateTimeImmutable('2026-12-22'), [$inactive], []);

        self::assertCount(1, $planning->rows);
    }

    public function testUnavailabilitiesAreShownOnEachDayTheyCover(): void
    {
        $robert = RideFactory::driver(lastName: 'Robert');
        $holidays = new DriverUnavailability($robert, new \DateTimeImmutable('2026-12-23 14:00'), new \DateTimeImmutable('2026-12-25 00:00'), 'Congés', new \DateTimeImmutable());

        $row = WeekPlanning::build(new \DateTimeImmutable('2026-12-22'), [$robert], [], [$holidays])->rows[1];

        self::assertSame([], $row->absencesOn(new \DateTimeImmutable('2026-12-22')));
        self::assertSame([$holidays], $row->absencesOn(new \DateTimeImmutable('2026-12-23')));
        self::assertSame([$holidays], $row->absencesOn(new \DateTimeImmutable('2026-12-24')));
        self::assertSame([], $row->absencesOn(new \DateTimeImmutable('2026-12-25')));
    }
}

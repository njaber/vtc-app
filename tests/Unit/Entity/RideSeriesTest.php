<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\RideSeries;
use App\Entity\RideSeriesStatus;
use App\Entity\VehicleCategory;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class RideSeriesTest extends TestCase
{
    public function testOccurrencesFollowTheWeekdaysAndTheTime(): void
    {
        $series = self::series([1, 3, 5], '08:15', '2026-12-14');

        $occurrences = $series->occurrencesUntil(new \DateTimeImmutable('2026-12-14 09:00'), new \DateTimeImmutable('2026-12-21'));

        self::assertSame(['2026-12-16 08:15', '2026-12-18 08:15', '2026-12-21 08:15'], array_map(static fn (\DateTimeImmutable $d) => $d->format('Y-m-d H:i'), $occurrences));
        self::assertSame('lun., mer., ven. à 08 h 15', $series->describeSchedule());
    }

    public function testGeneratedDaysAreNotRepeatedAndEndDateIsRespected(): void
    {
        $series = self::series([1, 2, 3, 4, 5], '08:00', '2026-12-14', '2026-12-17');
        $series->markGeneratedUntil(new \DateTimeImmutable('2026-12-15'));

        $occurrences = $series->occurrencesUntil(new \DateTimeImmutable('2026-12-14 06:00'), new \DateTimeImmutable('2026-12-31'));

        self::assertSame(['2026-12-16', '2026-12-17'], array_map(static fn (\DateTimeImmutable $d) => $d->format('Y-m-d'), $occurrences));
    }

    public function testSuspendedSeriesProducesNothingAndResumeSkipsThePast(): void
    {
        $series = self::series([1, 2, 3, 4, 5, 6, 7], '08:00', '2026-12-01');
        $series->suspend();
        self::assertSame([], $series->occurrencesUntil(new \DateTimeImmutable('2026-12-14'), new \DateTimeImmutable('2026-12-20')));

        $series->resume(new \DateTimeImmutable('2026-12-14 10:00'));
        self::assertSame(RideSeriesStatus::Active, $series->getStatus());
        self::assertSame('2026-12-14', $series->occurrencesUntil(new \DateTimeImmutable('2026-12-01'), new \DateTimeImmutable('2026-12-20'))[0]->format('Y-m-d'));

        $series->end(new \DateTimeImmutable('2026-12-16 10:00'));
        self::assertSame('2026-12-16', $series->getEndsOn()?->format('Y-m-d'));
        $this->expectException(\DomainException::class);
        $series->suspend();
    }

    public function testAtLeastOneValidWeekday(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::series([], '08:00', '2026-12-14');
    }

    /**
     * @param list<int> $weekdays
     */
    private static function series(array $weekdays, string $time, string $startsOn, ?string $endsOn = null): RideSeries
    {
        return new RideSeries(
            RideFactory::customer(),
            'Gare de Lyon, Paris',
            'La Défense, Puteaux',
            11.5,
            false,
            VehicleCategory::Standard,
            1,
            null,
            $weekdays,
            $time,
            new \DateTimeImmutable($startsOn),
            null === $endsOn ? null : new \DateTimeImmutable($endsOn),
            new \DateTimeImmutable('2026-12-10'),
        );
    }
}

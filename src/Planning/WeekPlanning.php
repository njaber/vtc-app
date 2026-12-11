<?php

declare(strict_types=1);

namespace App\Planning;

use App\Entity\Driver;
use App\Entity\DriverUnavailability;
use App\Entity\Ride;

final readonly class WeekPlanning
{
    /**
     * @param list<\DateTimeImmutable> $days
     * @param list<PlanningRow>        $rows
     */
    private function __construct(
        public \DateTimeImmutable $monday,
        public array $days,
        public array $rows,
    ) {
    }

    /**
     * @param list<Driver>               $drivers
     * @param list<Ride>                 $rides
     * @param list<DriverUnavailability> $unavailabilities
     */
    public static function build(\DateTimeImmutable $anyDay, array $drivers, array $rides, array $unavailabilities = []): self
    {
        $monday = self::mondayOf($anyDay);
        $days = array_map(static fn (int $i) => $monday->modify("+{$i} days"), range(0, 6));

        $unassigned = [];
        $byDriver = [];
        foreach ($rides as $ride) {
            $driver = $ride->getDriver();
            if (null === $driver) {
                $unassigned[] = $ride;
            } else {
                $byDriver[spl_object_id($driver)][] = $ride;
            }
        }

        $absences = [];
        foreach ($unavailabilities as $unavailability) {
            $absences[spl_object_id($unavailability->getDriver())][] = $unavailability;
        }

        $rows = [PlanningRow::of(null, $days, $unassigned)];
        foreach ($drivers as $driver) {
            $driverRides = $byDriver[spl_object_id($driver)] ?? [];
            if ($driver->isActive() || [] !== $driverRides) {
                $rows[] = PlanningRow::of($driver, $days, $driverRides, $absences[spl_object_id($driver)] ?? []);
            }
        }

        return new self($monday, $days, $rows);
    }

    public static function mondayOf(\DateTimeImmutable $day): \DateTimeImmutable
    {
        return $day->setTime(0, 0)->modify('monday this week');
    }

    public function end(): \DateTimeImmutable
    {
        return $this->monday->modify('+7 days');
    }

    public function previousWeek(): string
    {
        return $this->monday->modify('-7 days')->format('o-\WW');
    }

    public function nextWeek(): string
    {
        return $this->monday->modify('+7 days')->format('o-\WW');
    }

    public function rideCount(): int
    {
        return array_sum(array_map(static fn (PlanningRow $row) => $row->rideCount(), $this->rows));
    }
}

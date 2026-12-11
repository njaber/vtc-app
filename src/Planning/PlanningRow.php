<?php

declare(strict_types=1);

namespace App\Planning;

use App\Entity\Driver;
use App\Entity\DriverUnavailability;
use App\Entity\Ride;

final readonly class PlanningRow
{
    /**
     * @param array<string, list<Ride>>                 $cells    rides by day (Y-m-d)
     * @param array<string, list<DriverUnavailability>> $absences by day (Y-m-d)
     */
    private function __construct(
        public ?Driver $driver,
        public array $cells,
        public array $absences,
    ) {
    }

    /**
     * @param list<\DateTimeImmutable>   $days
     * @param list<Ride>                 $rides
     * @param list<DriverUnavailability> $unavailabilities
     */
    public static function of(?Driver $driver, array $days, array $rides, array $unavailabilities = []): self
    {
        $cells = [];
        foreach ($days as $day) {
            $cells[$day->format('Y-m-d')] = [];
        }
        foreach ($rides as $ride) {
            $key = $ride->getPickupAt()->format('Y-m-d');
            if (\array_key_exists($key, $cells)) {
                $cells[$key][] = $ride;
            }
        }

        $absences = [];
        foreach ($days as $day) {
            $absences[$day->format('Y-m-d')] = array_values(array_filter($unavailabilities, static fn (DriverUnavailability $u) => $u->overlapsDay($day)));
        }

        return new self($driver, $cells, $absences);
    }

    /**
     * @return list<DriverUnavailability>
     */
    public function absencesOn(\DateTimeImmutable $day): array
    {
        return $this->absences[$day->format('Y-m-d')] ?? [];
    }

    /**
     * @return list<Ride>
     */
    public function ridesOn(\DateTimeImmutable $day): array
    {
        return $this->cells[$day->format('Y-m-d')] ?? [];
    }

    public function rideCount(): int
    {
        return array_sum(array_map('count', $this->cells));
    }
}

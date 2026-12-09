<?php

declare(strict_types=1);

namespace App\Planning;

use App\Entity\Driver;
use App\Entity\Ride;

final readonly class PlanningRow
{
    /**
     * @param array<string, list<Ride>> $cells rides by day (Y-m-d)
     */
    private function __construct(
        public ?Driver $driver,
        public array $cells,
    ) {
    }

    /**
     * @param list<\DateTimeImmutable> $days
     * @param list<Ride>               $rides
     */
    public static function of(?Driver $driver, array $days, array $rides): self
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

        return new self($driver, $cells);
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

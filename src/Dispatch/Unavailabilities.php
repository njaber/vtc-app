<?php

declare(strict_types=1);

namespace App\Dispatch;

use App\Booking\RideWorkflow;
use App\Entity\Driver;
use App\Entity\DriverUnavailability;
use App\Repository\DriverUnavailabilityRepository;
use App\Repository\RideRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class Unavailabilities
{
    public function __construct(
        private DriverUnavailabilityRepository $unavailabilities,
        private RideRepository $rides,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function declare(Driver $driver, UnavailabilityRequest $request): DriverUnavailability
    {
        if (null === $request->startsAt || null === $request->endsAt) {
            throw new \InvalidArgumentException('Période incomplète.');
        }

        $now = $this->clock->now();
        if ($request->endsAt <= $now) {
            throw UnavailabilityConflict::inThePast();
        }
        if ($this->unavailabilities->hasOverlap($driver, $request->startsAt, $request->endsAt)) {
            throw UnavailabilityConflict::overlapping();
        }

        $busy = $this->rides->findBusyForDriverBetween($driver, $request->startsAt->sub(new \DateInterval(RideWorkflow::DRIVER_MARGIN)), $request->endsAt);
        if ([] !== $busy) {
            throw UnavailabilityConflict::withRides($busy);
        }

        $unavailability = new DriverUnavailability($driver, $request->startsAt, $request->endsAt, $request->reason, $now);
        $this->entityManager->persist($unavailability);
        $this->entityManager->flush();

        return $unavailability;
    }

    public function remove(DriverUnavailability $unavailability): void
    {
        $this->entityManager->remove($unavailability);
        $this->entityManager->flush();
    }
}

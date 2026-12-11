<?php

declare(strict_types=1);

namespace App\Dispatch;

use App\Booking\RideWorkflow;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Repository\DriverRepository;
use App\Repository\DriverUnavailabilityRepository;
use App\Repository\RideRepository;
use Twig\Attribute\AsTwigFunction;

final readonly class DriverSuggestions
{
    public function __construct(
        private DriverRepository $drivers,
        private RideRepository $rides,
        private DriverUnavailabilityRepository $unavailabilities,
    ) {
    }

    /**
     * @return list<DriverSuggestion>
     */
    #[AsTwigFunction('driver_suggestions')]
    public function for(Ride $ride, int $limit = 3): array
    {
        if (!\in_array($ride->getStatus(), [RideStatus::Booked, RideStatus::Assigned], true)) {
            return [];
        }

        $drivers = $this->drivers->findActiveFor($ride->getVehicleCategory());
        if ([] === $drivers) {
            return [];
        }

        $day = $ride->getPickupAt()->setTime(0, 0);
        $byDriver = [];
        foreach ($this->rides->findForDriversBetween($drivers, $day, $day->modify('+1 day')) as $other) {
            $byDriver[(int) $other->getDriver()?->getId()][] = $other;
        }
        $absences = [];
        foreach ($this->unavailabilities->findForDriversBetween($drivers, $ride->getPickupAt(), $ride->getPickupAt()->add(new \DateInterval(RideWorkflow::DRIVER_MARGIN))) as $absence) {
            $absences[(int) $absence->getDriver()->getId()][] = $absence;
        }
        $ratings = $this->drivers->ratingSummaries();

        $candidates = [];
        foreach ($drivers as $driver) {
            if ($driver === $ride->getDriver()) {
                continue;
            }
            $candidates[] = new DriverCandidate($driver, $byDriver[(int) $driver->getId()] ?? [], ($ratings[(int) $driver->getId()] ?? null)?->average, $absences[(int) $driver->getId()] ?? []);
        }

        return \array_slice(DriverRanking::rank($ride, $candidates), 0, $limit);
    }
}

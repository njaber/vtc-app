<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\Customer;
use App\Entity\RideSeries;
use App\Repository\RideRepository;
use App\Repository\RideSeriesRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class RecurringRides
{
    public const int HORIZON_DAYS = 7;
    private const string MINIMUM_NOTICE = '+1 hour';

    public function __construct(
        private RideBooker $booker,
        private RideWorkflow $workflow,
        private RideRepository $rides,
        private RideSeriesRepository $series,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function create(Customer $customer, RideSeriesRequest $request): RideSeries
    {
        if (null === $request->time || null === $request->startsOn || null === $request->distanceKm) {
            throw new \InvalidArgumentException('Trajet régulier incomplet.');
        }

        $series = new RideSeries(
            $customer,
            (string) $request->pickupAddress,
            (string) $request->dropoffAddress,
            $request->distanceKm,
            $request->toAirport,
            $request->vehicleCategory,
            $request->passengers,
            $request->notes,
            $request->weekdays,
            $request->time->format('H:i'),
            $request->startsOn,
            $request->endsOn,
            $this->clock->now(),
        );
        $this->entityManager->persist($series);
        $this->entityManager->flush();
        $this->generate($series);

        return $series;
    }

    public function generateDue(): int
    {
        $count = 0;
        foreach ($this->series->findActive() as $series) {
            $count += $this->generate($series);
        }

        return $count;
    }

    public function generate(RideSeries $series): int
    {
        $now = $this->clock->now();
        $horizon = $now->modify(\sprintf('+%d days', self::HORIZON_DAYS));
        $earliest = $now->modify(self::MINIMUM_NOTICE);
        $count = 0;

        foreach ($series->occurrencesUntil($now, $horizon) as $pickupAt) {
            if ($pickupAt < $earliest) {
                continue;
            }

            $booking = new RideBooking();
            $booking->customer = $series->getCustomer();
            $booking->pickupAddress = $series->getPickupAddress();
            $booking->dropoffAddress = $series->getDropoffAddress();
            $booking->pickupAt = $pickupAt;
            $booking->distanceKm = $series->getDistanceKm();
            $booking->toAirport = $series->isToAirport();
            $booking->vehicleCategory = $series->getVehicleCategory();
            $booking->passengers = $series->getPassengers();
            $booking->notes = $series->getNotes();
            $booking->series = $series;
            $this->booker->book($booking);
            ++$count;
        }

        $series->markGeneratedUntil($horizon);
        $this->entityManager->flush();

        return $count;
    }

    public function suspend(RideSeries $series): int
    {
        $series->suspend();

        return $this->cancelUpcoming($series);
    }

    public function resume(RideSeries $series): int
    {
        $series->resume($this->clock->now());
        $this->entityManager->flush();

        return $this->generate($series);
    }

    public function end(RideSeries $series): int
    {
        $series->end($this->clock->now());

        return $this->cancelUpcoming($series);
    }

    private function cancelUpcoming(RideSeries $series): int
    {
        $this->entityManager->flush();
        $cancelled = 0;
        foreach ($this->rides->findUpcomingInSeries($series, $this->clock->now()) as $ride) {
            if ($this->workflow->can($ride, RideTransition::Cancel)) {
                $this->workflow->cancel($ride);
                ++$cancelled;
            }
        }

        return $cancelled;
    }
}

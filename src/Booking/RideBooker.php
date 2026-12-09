<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\Ride;
use App\Pricing\PriceCalculator;
use App\Pricing\Trip;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class RideBooker
{
    public function __construct(
        private PriceCalculator $priceCalculator,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function book(RideBooking $booking): Ride
    {
        if (null === $booking->customer || null === $booking->pickupAt || null === $booking->distanceKm) {
            throw new \InvalidArgumentException('Réservation incomplète.');
        }

        $trip = new Trip($booking->distanceKm, $booking->toAirport);

        $ride = new Ride(
            customer: $booking->customer,
            pickupAddress: (string) $booking->pickupAddress,
            dropoffAddress: (string) $booking->dropoffAddress,
            pickupAt: $booking->pickupAt,
            trip: $trip,
            price: $this->priceCalculator->priceFor($trip),
            bookedAt: $this->clock->now(),
            passengers: $booking->passengers,
            notes: $booking->notes,
        );

        $this->entityManager->persist($ride);
        $this->entityManager->flush();

        return $ride;
    }
}

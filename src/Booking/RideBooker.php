<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Event\RideBooked;
use App\Entity\Ride;
use App\Pricing\PriceCalculator;
use App\Pricing\TimeSurcharges;
use App\Pricing\Trip;
use App\Promotion\PromoCodes;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final readonly class RideBooker
{
    public function __construct(
        private PriceCalculator $priceCalculator,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private EventDispatcherInterface $eventDispatcher,
        private PromoCodes $promoCodes,
        private TimeSurcharges $timeSurcharges,
    ) {
    }

    public function book(RideBooking $booking): Ride
    {
        if (null === $booking->customer || null === $booking->pickupAt || null === $booking->distanceKm) {
            throw new \InvalidArgumentException('Réservation incomplète.');
        }

        $customer = $booking->customer;
        $pickupAt = $booking->pickupAt;
        $trip = new Trip($booking->distanceKm, $booking->toAirport, $booking->vehicleCategory, $booking->pickupAt);
        $price = $this->priceCalculator->priceFor($trip);

        $ride = $this->entityManager->wrapInTransaction(function () use ($booking, $customer, $pickupAt, $trip, $price): Ride {
            $code = trim((string) $booking->promoCode);

            $ride = new Ride(
                customer: $customer,
                pickupAddress: (string) $booking->pickupAddress,
                dropoffAddress: (string) $booking->dropoffAddress,
                pickupAt: $pickupAt,
                trip: $trip,
                price: $price,
                bookedAt: $this->clock->now(),
                passengers: $booking->passengers,
                notes: $booking->notes,
                promoCode: '' === $code ? null : $this->promoCodes->redeem($code),
                surcharge: $this->timeSurcharges->forTrip($trip),
                series: $booking->series,
            );

            $this->entityManager->persist($ride);
            $this->entityManager->flush();

            return $ride;
        });
        $this->eventDispatcher->dispatch(new RideBooked($ride));

        return $ride;
    }
}

<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Event\RideBooked;
use App\Entity\Customer;
use App\Entity\Quote;
use App\Entity\Ride;
use App\Pricing\PriceCalculator;
use App\Pricing\TimeSurcharges;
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
        $stops = $booking->cleanStops();
        $trip = $booking->trip();
        $price = $this->priceCalculator->priceFor($trip);

        $ride = $this->entityManager->wrapInTransaction(function () use ($booking, $customer, $pickupAt, $trip, $price, $stops): Ride {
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
                stops: $stops,
            );

            $this->entityManager->persist($ride);
            $this->entityManager->flush();

            return $ride;
        });
        $this->eventDispatcher->dispatch(new RideBooked($ride));

        return $ride;
    }

    public function bookFromQuote(Quote $quote, Customer $customer): Ride
    {
        $ride = $this->entityManager->wrapInTransaction(function () use ($quote, $customer): Ride {
            $now = $this->clock->now();
            $ride = new Ride(
                customer: $customer,
                pickupAddress: $quote->getPickupAddress(),
                dropoffAddress: $quote->getDropoffAddress(),
                pickupAt: $quote->getPickupAt(),
                trip: $quote->getTrip(),
                price: $quote->getTotalIncludingTax(),
                bookedAt: $now,
                passengers: $quote->getPassengers(),
                notes: trim(\sprintf('Devis %s. %s', $quote->getNumber(), $quote->getNotes() ?? '')),
                surcharge: $quote->getTimeSurcharge(),
                stops: $quote->getStops(),
            );
            $quote->accept($ride, $now);

            $this->entityManager->persist($ride);
            $this->entityManager->flush();

            return $ride;
        });
        $this->eventDispatcher->dispatch(new RideBooked($ride));

        return $ride;
    }
}

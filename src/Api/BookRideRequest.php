<?php

declare(strict_types=1);

namespace App\Api;

use App\Booking\RideBooking;
use App\Entity\Customer;
use App\Geo\Itinerary;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class BookRideRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $pickupAddress,
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $dropoffAddress,
        #[Assert\GreaterThan('now', message: 'La prise en charge doit être dans le futur.')]
        public \DateTimeImmutable $pickupAt,
        #[Assert\Positive]
        #[Assert\LessThanOrEqual(1000)]
        public ?float $distanceKm = null,
        public ?bool $toAirport = null,
        #[Assert\Range(min: 1, max: 8)]
        public int $passengers = 1,
        #[Assert\Length(max: 2000)]
        public ?string $notes = null,
    ) {
    }

    public function toBooking(Customer $customer, ?Itinerary $itinerary = null): RideBooking
    {
        $booking = new RideBooking();
        $booking->customer = $customer;
        $booking->pickupAddress = $this->pickupAddress;
        $booking->dropoffAddress = $this->dropoffAddress;
        $booking->pickupAt = $this->pickupAt;
        $booking->distanceKm = $this->distanceKm ?? $itinerary?->distanceKm;
        $booking->toAirport = $this->toAirport ?? $itinerary?->toAirport() ?? false;
        $booking->passengers = $this->passengers;
        $booking->notes = $this->notes;

        return $booking;
    }
}

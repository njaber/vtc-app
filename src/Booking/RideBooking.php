<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\Customer;
use Symfony\Component\Validator\Constraints as Assert;

final class RideBooking
{
    #[Assert\NotNull(message: 'Choisissez un client.')]
    public ?Customer $customer = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $pickupAddress = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $dropoffAddress = null;

    #[Assert\NotNull]
    #[Assert\GreaterThan('now', message: 'La prise en charge doit être dans le futur.')]
    public ?\DateTimeImmutable $pickupAt = null;

    #[Assert\NotNull]
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(1000)]
    public ?float $distanceKm = null;

    public bool $toAirport = false;

    #[Assert\Range(min: 1, max: 8)]
    public int $passengers = 1;

    #[Assert\Length(max: 2000)]
    public ?string $notes = null;
}

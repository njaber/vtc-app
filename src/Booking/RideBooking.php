<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\Customer;
use App\Entity\RideSeries;
use App\Entity\VehicleCategory;
use App\Promotion\UsablePromoCode;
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

    #[Assert\NotNull]
    public VehicleCategory $vehicleCategory = VehicleCategory::Standard;

    #[Assert\Positive]
    #[Assert\Expression('value <= this.vehicleCategory.seats()', message: 'Trop de passagers pour cette gamme de véhicule (berline : 4 places, van : 7).')]
    public int $passengers = 1;

    #[Assert\Length(max: 2000)]
    public ?string $notes = null;

    #[UsablePromoCode]
    public ?string $promoCode = null;

    public ?RideSeries $series = null;
}

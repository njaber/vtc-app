<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\VehicleCategory;
use Symfony\Component\Validator\Constraints as Assert;

final class RideSeriesRequest
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $pickupAddress = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $dropoffAddress = null;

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

    /** @var list<int> */
    #[Assert\Count(min: 1, minMessage: 'Choisissez au moins un jour.')]
    public array $weekdays = [1, 2, 3, 4, 5];

    #[Assert\NotNull]
    public ?\DateTimeImmutable $time = null;

    #[Assert\NotNull]
    #[Assert\GreaterThanOrEqual('today', message: 'La série ne peut pas commencer dans le passé.')]
    public ?\DateTimeImmutable $startsOn = null;

    #[Assert\Expression('value === null or this.startsOn === null or value >= this.startsOn', message: 'La fin de la série précède son début.')]
    public ?\DateTimeImmutable $endsOn = null;

    #[Assert\Length(max: 2000)]
    public ?string $notes = null;
}

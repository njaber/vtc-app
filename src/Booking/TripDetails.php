<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\VehicleCategory;
use App\Pricing\Trip;
use Symfony\Component\Validator\Constraints as Assert;

trait TripDetails
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $pickupAddress = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $dropoffAddress = null;

    /** @var list<string> */
    #[Assert\Count(max: Trip::MAX_STOPS, maxMessage: 'Trois arrêts intermédiaires au plus.')]
    #[Assert\All([new Assert\NotBlank(), new Assert\Length(max: 255)])]
    public array $stops = [];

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

    /**
     * @return list<string>
     */
    public function cleanStops(): array
    {
        return array_values(array_filter(array_map(trim(...), $this->stops), static fn (string $stop) => '' !== $stop));
    }

    public function trip(): Trip
    {
        if (null === $this->distanceKm) {
            throw new \InvalidArgumentException('Distance manquante.');
        }

        return new Trip($this->distanceKm, $this->toAirport, $this->vehicleCategory, $this->pickupAt, \count($this->cleanStops()));
    }
}

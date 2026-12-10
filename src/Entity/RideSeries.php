<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\RideSeriesRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RideSeriesRepository::class)]
class RideSeries
{
    private const array DAYS = [1 => 'lun.', 2 => 'mar.', 3 => 'mer.', 4 => 'jeu.', 5 => 'ven.', 6 => 'sam.', 7 => 'dim.'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Customer $customer;

    #[ORM\Column(length: 255)]
    private string $pickupAddress;

    #[ORM\Column(length: 255)]
    private string $dropoffAddress;

    #[ORM\Column]
    private float $distanceKm;

    #[ORM\Column]
    private bool $toAirport;

    #[ORM\Column(length: 20, enumType: VehicleCategory::class)]
    private VehicleCategory $vehicleCategory;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $passengers;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes;

    /** @var list<int> */
    #[ORM\Column(type: Types::JSON)]
    private array $weekdays;

    #[ORM\Column(length: 5)]
    private string $time;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $startsOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endsOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $generatedUntil = null;

    #[ORM\Column(length: 10, enumType: RideSeriesStatus::class)]
    private RideSeriesStatus $status = RideSeriesStatus::Active;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /**
     * @param list<int> $weekdays ISO-8601 (1 = lundi … 7 = dimanche)
     */
    public function __construct(
        Customer $customer,
        string $pickupAddress,
        string $dropoffAddress,
        float $distanceKm,
        bool $toAirport,
        VehicleCategory $vehicleCategory,
        int $passengers,
        ?string $notes,
        array $weekdays,
        string $time,
        \DateTimeImmutable $startsOn,
        ?\DateTimeImmutable $endsOn,
        \DateTimeImmutable $createdAt,
    ) {
        $weekdays = array_values(array_unique($weekdays));
        sort($weekdays);
        if ([] === $weekdays || array_any($weekdays, static fn (int $day) => $day < 1 || $day > 7)) {
            throw new \InvalidArgumentException('Choisissez au moins un jour de la semaine.');
        }
        if (1 !== preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw new \InvalidArgumentException('Heure invalide.');
        }
        if (null !== $endsOn && $endsOn < $startsOn) {
            throw new \InvalidArgumentException('La fin de la série précède son début.');
        }

        $this->customer = $customer;
        $this->pickupAddress = $pickupAddress;
        $this->dropoffAddress = $dropoffAddress;
        $this->distanceKm = $distanceKm;
        $this->toAirport = $toAirport;
        $this->vehicleCategory = $vehicleCategory;
        $this->passengers = $passengers;
        $this->notes = $notes;
        $this->weekdays = $weekdays;
        $this->time = $time;
        $this->startsOn = $startsOn->setTime(0, 0);
        $this->endsOn = $endsOn?->setTime(0, 0);
        $this->createdAt = $createdAt;
    }

    /**
     * @return list<\DateTimeImmutable>
     */
    public function occurrencesUntil(\DateTimeImmutable $after, \DateTimeImmutable $lastDay): array
    {
        if (RideSeriesStatus::Active !== $this->status) {
            return [];
        }

        $day = max($this->startsOn, $after->setTime(0, 0));
        if (null !== $this->generatedUntil) {
            $day = max($day, $this->generatedUntil->modify('+1 day'));
        }
        $lastDay = null === $this->endsOn ? $lastDay->setTime(0, 0) : min($this->endsOn, $lastDay->setTime(0, 0));
        [$hours, $minutes] = array_map(intval(...), explode(':', $this->time));

        $occurrences = [];
        for (; $day <= $lastDay; $day = $day->modify('+1 day')) {
            $pickupAt = $day->setTime($hours, $minutes);
            if ($pickupAt > $after && \in_array((int) $day->format('N'), $this->weekdays, true)) {
                $occurrences[] = $pickupAt;
            }
        }

        return $occurrences;
    }

    public function markGeneratedUntil(\DateTimeImmutable $day): void
    {
        $day = $day->setTime(0, 0);
        if (null === $this->generatedUntil || $day > $this->generatedUntil) {
            $this->generatedUntil = $day;
        }
    }

    public function suspend(): void
    {
        if (RideSeriesStatus::Active !== $this->status) {
            throw new \DomainException('Seule une série active peut être suspendue.');
        }
        $this->status = RideSeriesStatus::Suspended;
    }

    public function resume(\DateTimeImmutable $today): void
    {
        if (RideSeriesStatus::Suspended !== $this->status) {
            throw new \DomainException('Seule une série suspendue peut reprendre.');
        }
        $this->status = RideSeriesStatus::Active;
        $this->generatedUntil = null;
        $this->markGeneratedUntil($today->modify('-1 day'));
    }

    public function end(\DateTimeImmutable $today): void
    {
        if (RideSeriesStatus::Ended === $this->status) {
            throw new \DomainException('Cette série est déjà terminée.');
        }
        $this->status = RideSeriesStatus::Ended;
        $this->endsOn = max($this->startsOn, $today->setTime(0, 0));
    }

    public function describeSchedule(): string
    {
        return \sprintf('%s à %s', implode(', ', array_map(static fn (int $day) => self::DAYS[$day], $this->weekdays)), str_replace(':', ' h ', $this->time));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    public function getPickupAddress(): string
    {
        return $this->pickupAddress;
    }

    public function getDropoffAddress(): string
    {
        return $this->dropoffAddress;
    }

    public function getDistanceKm(): float
    {
        return $this->distanceKm;
    }

    public function isToAirport(): bool
    {
        return $this->toAirport;
    }

    public function getVehicleCategory(): VehicleCategory
    {
        return $this->vehicleCategory;
    }

    public function getPassengers(): int
    {
        return $this->passengers;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    /** @return list<int> */
    public function getWeekdays(): array
    {
        return $this->weekdays;
    }

    public function getTime(): string
    {
        return $this->time;
    }

    public function getStartsOn(): \DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function getEndsOn(): ?\DateTimeImmutable
    {
        return $this->endsOn;
    }

    public function getGeneratedUntil(): ?\DateTimeImmutable
    {
        return $this->generatedUntil;
    }

    public function getStatus(): RideSeriesStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}

<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MaintenanceItemRepository;
use App\Shared\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MaintenanceItemRepository::class)]
class MaintenanceItem
{
    public const string DUE_SOON = '+30 days';
    public const int DUE_SOON_KM = 1_000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'maintenanceItems')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Vehicle $vehicle;

    #[ORM\Column(length: 30, enumType: MaintenanceType::class)]
    private MaintenanceType $type;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dueOn;

    #[ORM\Column(nullable: true)]
    private ?int $dueKm;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $notes;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $doneOn = null;

    #[ORM\Column(nullable: true)]
    private ?int $doneKm = null;

    #[ORM\Column(nullable: true)]
    private ?int $costCents = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $alertSentAt = null;

    public function __construct(Vehicle $vehicle, MaintenanceType $type, ?\DateTimeImmutable $dueOn, ?int $dueKm, ?string $notes = null)
    {
        if (null === $dueOn && null === $dueKm) {
            throw new \DomainException('Indiquez une échéance : une date, un kilométrage, ou les deux.');
        }
        if (null !== $dueKm && $dueKm < 0) {
            throw new \DomainException('Kilométrage invalide.');
        }

        $notes = null === $notes ? '' : trim($notes);
        $this->vehicle = $vehicle;
        $this->type = $type;
        $this->dueOn = $dueOn?->setTime(0, 0);
        $this->dueKm = $dueKm;
        $this->notes = '' === $notes ? null : $notes;
    }

    public function complete(\DateTimeImmutable $doneOn, ?int $doneKm, ?Money $cost): void
    {
        if (null !== $this->doneOn) {
            throw new \DomainException('Cette intervention est déjà faite.');
        }
        if (null !== $doneKm && $doneKm < 0) {
            throw new \DomainException('Kilométrage invalide.');
        }

        $this->doneOn = $doneOn->setTime(0, 0);
        $this->doneKm = $doneKm;
        $this->costCents = $cost?->cents;
    }

    public function next(): ?self
    {
        $interval = $this->type->interval();
        if (null === $interval || null === $this->doneOn) {
            return null;
        }

        $dueOn = null === $interval['months'] ? null : $this->doneOn->modify(\sprintf('+%d months', $interval['months']));
        $dueKm = null === $interval['km'] || null === $this->doneKm ? null : $this->doneKm + $interval['km'];

        return null === $dueOn && null === $dueKm ? null : new self($this->vehicle, $this->type, $dueOn, $dueKm);
    }

    public function isDone(): bool
    {
        return null !== $this->doneOn;
    }

    public function isOverdueOn(\DateTimeImmutable $day, ?int $mileageKm): bool
    {
        if ($this->isDone()) {
            return false;
        }

        return (null !== $this->dueOn && $day->format('Y-m-d') > $this->dueOn->format('Y-m-d'))
            || (null !== $this->dueKm && null !== $mileageKm && $mileageKm >= $this->dueKm);
    }

    public function statusOn(\DateTimeImmutable $now): MaintenanceStatus
    {
        $mileage = $this->vehicle->getMileageKm();

        return match (true) {
            $this->isDone() => MaintenanceStatus::Done,
            $this->isOverdueOn($now, $mileage) => MaintenanceStatus::Overdue,
            (null !== $this->dueOn && $this->dueOn <= $now->modify(self::DUE_SOON))
                || (null !== $this->dueKm && null !== $mileage && $mileage >= $this->dueKm - self::DUE_SOON_KM) => MaintenanceStatus::DueSoon,
            default => MaintenanceStatus::Planned,
        };
    }

    public function needsAlert(\DateTimeImmutable $now): bool
    {
        return null === $this->alertSentAt && \in_array($this->statusOn($now), [MaintenanceStatus::DueSoon, MaintenanceStatus::Overdue], true);
    }

    public function markAlertSent(\DateTimeImmutable $at): void
    {
        $this->alertSentAt ??= $at;
    }

    public function describeDue(): string
    {
        $parts = [];
        if (null !== $this->dueOn) {
            $parts[] = 'le '.$this->dueOn->format('d/m/Y');
        }
        if (null !== $this->dueKm) {
            $parts[] = 'à '.number_format($this->dueKm, 0, ',', ' ').' km';
        }

        return implode(' ou ', $parts);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVehicle(): Vehicle
    {
        return $this->vehicle;
    }

    public function getType(): MaintenanceType
    {
        return $this->type;
    }

    public function getDueOn(): ?\DateTimeImmutable
    {
        return $this->dueOn;
    }

    public function getDueKm(): ?int
    {
        return $this->dueKm;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getDoneOn(): ?\DateTimeImmutable
    {
        return $this->doneOn;
    }

    public function getDoneKm(): ?int
    {
        return $this->doneKm;
    }

    public function getCost(): ?Money
    {
        return null === $this->costCents ? null : Money::fromCents($this->costCents);
    }

    public function getAlertSentAt(): ?\DateTimeImmutable
    {
        return $this->alertSentAt;
    }
}

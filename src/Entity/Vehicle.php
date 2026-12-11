<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\VehicleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: VehicleRepository::class)]
#[UniqueEntity('licensePlate', message: 'Cette immatriculation est déjà enregistrée.')]
class Vehicle
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $model = null;

    #[ORM\Column(length: 15, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[A-Z]{2}-\d{3}-[A-Z]{2}$/', message: 'Format attendu : AB-123-CD.')]
    private ?string $licensePlate = null;

    #[ORM\Column(length: 20, enumType: VehicleCategory::class)]
    #[Assert\NotNull]
    private ?VehicleCategory $category = VehicleCategory::Standard;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $mileageKm = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $outOfServiceSince = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $outOfServiceReason = null;

    /** @var Collection<int, MaintenanceItem> */
    #[ORM\OneToMany(targetEntity: MaintenanceItem::class, mappedBy: 'vehicle', cascade: ['persist'])]
    #[ORM\OrderBy(['dueOn' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $maintenanceItems;

    public function __construct()
    {
        $this->maintenanceItems = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getModel(): ?string
    {
        return $this->model;
    }

    public function setModel(?string $model): void
    {
        $this->model = $model;
    }

    public function getLicensePlate(): ?string
    {
        return $this->licensePlate;
    }

    public function setLicensePlate(?string $licensePlate): void
    {
        $this->licensePlate = null === $licensePlate ? null : mb_strtoupper(trim($licensePlate));
    }

    public function getCategory(): ?VehicleCategory
    {
        return $this->category;
    }

    public function setCategory(?VehicleCategory $category): void
    {
        $this->category = $category;
    }

    public function getMileageKm(): ?int
    {
        return $this->mileageKm;
    }

    public function setMileageKm(?int $mileageKm): void
    {
        $this->mileageKm = $mileageKm;
    }

    public function recordMileage(int $km): void
    {
        if ($km < 0 || (null !== $this->mileageKm && $km < $this->mileageKm)) {
            throw new \DomainException(\sprintf('Le compteur ne peut pas reculer (dernier relevé : %s km).', number_format((int) $this->mileageKm, 0, ',', ' ')));
        }

        $this->mileageKm = $km;
    }

    public function putOutOfService(string $reason, \DateTimeImmutable $at): void
    {
        $reason = trim($reason);
        if ('' === $reason) {
            throw new \DomainException('Indiquez la raison de l\'immobilisation.');
        }
        if ($this->isOutOfService()) {
            throw new \DomainException('Ce véhicule est déjà immobilisé.');
        }

        $this->outOfServiceSince = $at;
        $this->outOfServiceReason = $reason;
    }

    public function returnToService(): void
    {
        if (!$this->isOutOfService()) {
            throw new \DomainException('Ce véhicule est déjà en service.');
        }

        $this->outOfServiceSince = null;
        $this->outOfServiceReason = null;
    }

    public function isOutOfService(): bool
    {
        return null !== $this->outOfServiceSince;
    }

    public function getOutOfServiceSince(): ?\DateTimeImmutable
    {
        return $this->outOfServiceSince;
    }

    public function getOutOfServiceReason(): ?string
    {
        return $this->outOfServiceReason;
    }

    public function scheduleMaintenance(MaintenanceType $type, ?\DateTimeImmutable $dueOn, ?int $dueKm, ?string $notes = null): MaintenanceItem
    {
        $item = new MaintenanceItem($this, $type, $dueOn, $dueKm, $notes);
        $this->maintenanceItems->add($item);

        return $item;
    }

    /** @return Collection<int, MaintenanceItem> */
    public function getMaintenanceItems(): Collection
    {
        return $this->maintenanceItems;
    }

    /**
     * @return list<MaintenanceItem>
     */
    public function getPendingMaintenance(): array
    {
        return array_values($this->maintenanceItems->filter(static fn (MaintenanceItem $item) => !$item->isDone())->toArray());
    }

    /**
     * @return list<MaintenanceItem>
     */
    public function getMaintenanceHistory(): array
    {
        $done = array_values($this->maintenanceItems->filter(static fn (MaintenanceItem $item) => $item->isDone())->toArray());
        usort($done, static fn (MaintenanceItem $a, MaintenanceItem $b) => $b->getDoneOn() <=> $a->getDoneOn());

        return $done;
    }

    /**
     * @return list<string>
     */
    public function serviceIssuesOn(\DateTimeImmutable $day): array
    {
        $issues = [];
        if ($this->isOutOfService()) {
            $issues[] = \sprintf('véhicule immobilisé (%s)', $this->outOfServiceReason);
        }
        foreach ($this->getPendingMaintenance() as $item) {
            if ($item->getType()->blocksWhenOverdue() && $item->isOverdueOn($day, $this->mileageKm)) {
                $issues[] = \sprintf('%s dépassé (échéance %s)', mb_lcfirst($item->getType()->label()), $item->describeDue());
            }
        }

        return $issues;
    }

    public function maintenanceStatusOn(\DateTimeImmutable $now): ?MaintenanceStatus
    {
        $worst = null;
        foreach ($this->getPendingMaintenance() as $item) {
            $status = $item->statusOn($now);
            if (MaintenanceStatus::Overdue === $status) {
                return $status;
            }
            if (MaintenanceStatus::DueSoon === $status) {
                $worst = $status;
            }
        }

        return $worst;
    }

    public function __toString(): string
    {
        return \sprintf('%s · %s (%s)', $this->model, $this->licensePlate, $this->category?->label());
    }
}

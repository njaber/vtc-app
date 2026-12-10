<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\VehicleRepository;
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

    public function __toString(): string
    {
        return \sprintf('%s · %s (%s)', $this->model, $this->licensePlate, $this->category?->label());
    }
}

<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DriverRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DriverRepository::class)]
#[UniqueEntity('email', message: 'Un chauffeur utilise déjà cette adresse e-mail.')]
#[UniqueEntity('vtcCardNumber', message: 'Cette carte VTC est déjà enregistrée.')]
#[UniqueEntity('vehicle', message: 'Ce véhicule est déjà attribué à un autre chauffeur.')]
class Driver
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $firstName = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $lastName = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private ?string $email = null;

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^\+?[0-9 .()-]{6,30}$/', message: 'Numéro de téléphone invalide.')]
    private ?string $phone = null;

    #[ORM\Column(length: 30, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 30)]
    private ?string $vtcCardNumber = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(unique: true, onDelete: 'SET NULL')]
    private ?Vehicle $vehicle = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    /** @var Collection<int, DriverDocument> */
    #[ORM\OneToMany(targetEntity: DriverDocument::class, mappedBy: 'driver', cascade: ['persist'])]
    private Collection $documents;

    public function __construct()
    {
        $this->documents = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): void
    {
        $this->firstName = $firstName;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): void
    {
        $this->lastName = $lastName;
    }

    public function getFullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $this->email = null === $email ? null : mb_strtolower(trim($email));
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): void
    {
        $this->phone = $phone;
    }

    public function getVtcCardNumber(): ?string
    {
        return $this->vtcCardNumber;
    }

    public function setVtcCardNumber(?string $vtcCardNumber): void
    {
        $this->vtcCardNumber = $vtcCardNumber;
    }

    public function getVehicle(): ?Vehicle
    {
        return $this->vehicle;
    }

    public function setVehicle(?Vehicle $vehicle): void
    {
        $this->vehicle = $vehicle;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    /** @return Collection<int, DriverDocument> */
    public function getDocuments(): Collection
    {
        return $this->documents;
    }

    public function getDocument(DriverDocumentType $type): ?DriverDocument
    {
        return $this->documents->findFirst(static fn (int $key, DriverDocument $document) => $document->getType() === $type);
    }

    public function addDocument(DriverDocument $document): void
    {
        if ($document->getDriver() !== $this) {
            throw new \LogicException('Ce document appartient à un autre chauffeur.');
        }
        $existing = $this->getDocument($document->getType());
        if (null !== $existing && $existing !== $document) {
            throw new \DomainException(\sprintf('Le document « %s » est déjà enregistré : renouvelez-le.', $document->getType()->label()));
        }

        if (null === $existing) {
            $this->documents->add($document);
        }
    }

    public function removeDocument(DriverDocument $document): void
    {
        $this->documents->removeElement($document);
    }

    /**
     * @return list<array{type: DriverDocumentType, document: ?DriverDocument, status: DriverDocumentStatus}>
     */
    public function documentChecklist(\DateTimeImmutable $on): array
    {
        return array_map(function (DriverDocumentType $type) use ($on): array {
            $document = $this->getDocument($type);

            return ['type' => $type, 'document' => $document, 'status' => $document?->statusOn($on) ?? DriverDocumentStatus::Missing];
        }, DriverDocumentType::cases());
    }

    /**
     * @return list<DriverDocumentType>
     */
    public function documentIssuesOn(\DateTimeImmutable $day): array
    {
        return array_values(array_map(
            static fn (array $item) => $item['type'],
            array_filter($this->documentChecklist($day), static fn (array $item) => $item['status']->blocksAssignment()),
        ));
    }

    public function __toString(): string
    {
        return null === $this->vehicle ? $this->getFullName() : \sprintf('%s — %s', $this->getFullName(), $this->vehicle);
    }
}

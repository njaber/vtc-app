<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\InvoiceRepository;
use App\Shared\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: InvoiceRepository::class)]
class Invoice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    private string $number;

    #[ORM\OneToOne(inversedBy: 'invoice')]
    #[ORM\JoinColumn(nullable: false, unique: true)]
    private Ride $ride;

    #[ORM\Column(length: 255)]
    private string $billedName;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $billedCompany;

    #[ORM\Column(length: 180)]
    private string $billedEmail;

    #[ORM\Column(type: Types::TEXT)]
    private string $description;

    #[ORM\Column]
    private int $totalCents;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $vatRate;

    #[ORM\Column]
    private \DateTimeImmutable $issuedAt;

    public function __construct(string $number, Ride $ride, int $vatRate, \DateTimeImmutable $issuedAt)
    {
        if (RideStatus::Completed !== $ride->getStatus()) {
            throw new \DomainException('Seule une course terminée peut être facturée.');
        }
        if ($vatRate < 0 || $vatRate > 100) {
            throw new \InvalidArgumentException('Taux de TVA invalide.');
        }

        $customer = $ride->getCustomer();

        $this->number = $number;
        $this->ride = $ride;
        $this->billedName = $customer->getFullName();
        $this->billedCompany = $customer->getCompany();
        $this->billedEmail = (string) $customer->getEmail();
        $this->description = \sprintf(
            'Course %s du %s : %s → %s (%s km)',
            $ride->getReference(),
            $ride->getPickupAt()->format('d/m/Y H:i'),
            $ride->getPickupAddress(),
            $ride->getDropoffAddress(),
            number_format($ride->getDistanceKm(), 1, ',', ''),
        );
        $this->totalCents = $ride->getPrice()->cents;
        $this->vatRate = $vatRate;
        $this->issuedAt = $issuedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getRide(): Ride
    {
        return $this->ride;
    }

    public function getBilledName(): string
    {
        return $this->billedName;
    }

    public function getBilledCompany(): ?string
    {
        return $this->billedCompany;
    }

    public function getBilledEmail(): string
    {
        return $this->billedEmail;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getVatRate(): int
    {
        return $this->vatRate;
    }

    public function getIssuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getTotalIncludingTax(): Money
    {
        return Money::fromCents($this->totalCents);
    }

    public function getTotalExcludingTax(): Money
    {
        return Money::fromCents((int) round($this->totalCents * 100 / (100 + $this->vatRate)));
    }

    public function getVatAmount(): Money
    {
        return $this->getTotalIncludingTax()->subtract($this->getTotalExcludingTax());
    }
}

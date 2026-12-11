<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TipRepository;
use App\Shared\Money;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TipRepository::class)]
#[ORM\Index(columns: ['paid_at'])]
class Tip
{
    public const int MIN_CENTS = 100;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true)]
    private Ride $ride;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Driver $driver;

    #[ORM\Column]
    private int $amountCents;

    #[ORM\Column(length: 255, unique: true)]
    private string $reference;

    #[ORM\Column]
    private \DateTimeImmutable $paidAt;

    public function __construct(Ride $ride, Money $amount, string $reference, \DateTimeImmutable $paidAt)
    {
        if (RideStatus::Completed !== $ride->getStatus()) {
            throw new \DomainException('Un pourboire ne se laisse qu\'après une course terminée.');
        }
        $driver = $ride->getDriver() ?? throw new \DomainException('Cette course n\'a pas de chauffeur.');
        if ($amount->cents < self::MIN_CENTS) {
            throw new \DomainException(\sprintf('Un pourboire est d\'au moins %s.', Money::fromCents(self::MIN_CENTS)->format()));
        }

        $this->ride = $ride;
        $this->driver = $driver;
        $this->amountCents = $amount->cents;
        $this->reference = $reference;
        $this->paidAt = $paidAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRide(): Ride
    {
        return $this->ride;
    }

    public function getDriver(): Driver
    {
        return $this->driver;
    }

    public function getAmount(): Money
    {
        return Money::fromCents($this->amountCents);
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getPaidAt(): \DateTimeImmutable
    {
        return $this->paidAt;
    }
}

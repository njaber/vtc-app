<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DriverUnavailabilityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DriverUnavailabilityRepository::class)]
#[ORM\Index(columns: ['starts_at', 'ends_at'])]
class DriverUnavailability
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Driver $driver;

    #[ORM\Column]
    private \DateTimeImmutable $startsAt;

    #[ORM\Column]
    private \DateTimeImmutable $endsAt;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $reason;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Driver $driver, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt, ?string $reason, \DateTimeImmutable $createdAt)
    {
        if ($endsAt <= $startsAt) {
            throw new \DomainException('La fin de l\'indisponibilité doit suivre son début.');
        }

        $reason = null === $reason ? '' : trim($reason);
        $this->driver = $driver;
        $this->startsAt = $startsAt;
        $this->endsAt = $endsAt;
        $this->reason = '' === $reason ? null : $reason;
        $this->createdAt = $createdAt;
    }

    public function overlaps(\DateTimeImmutable $from, \DateTimeImmutable $until): bool
    {
        return $this->startsAt < $until && $this->endsAt > $from;
    }

    public function overlapsDay(\DateTimeImmutable $day): bool
    {
        $start = $day->setTime(0, 0);

        return $this->overlaps($start, $start->modify('+1 day'));
    }

    public function labelOn(\DateTimeImmutable $day): string
    {
        $start = $day->setTime(0, 0);
        $end = $start->modify('+1 day');
        if ($this->startsAt <= $start && $this->endsAt >= $end) {
            return 'Journée';
        }

        return \sprintf('%s–%s', max($this->startsAt, $start)->format('H:i'), $this->endsAt >= $end ? '24:00' : $this->endsAt->format('H:i'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDriver(): Driver
    {
        return $this->driver;
    }

    public function getStartsAt(): \DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}

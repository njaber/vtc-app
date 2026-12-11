<?php

declare(strict_types=1);

namespace App\Entity;

use App\Compliance\StoredFile;
use App\Repository\RideExpenseRepository;
use App\Shared\Money;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RideExpenseRepository::class)]
#[ORM\Index(columns: ['status'])]
class RideExpense
{
    public const int MAX_AMOUNT_CENTS = 50_000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'expenses')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Ride $ride;

    #[ORM\Column(length: 20, enumType: RideExpenseType::class)]
    private RideExpenseType $type;

    #[ORM\Column]
    private int $amountCents;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $description;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $fileName = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $originalFileName = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $mimeType = null;

    #[ORM\Column(length: 20, enumType: RideExpenseStatus::class)]
    private RideExpenseStatus $status = RideExpenseStatus::Pending;

    #[ORM\Column]
    private \DateTimeImmutable $declaredAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $rejectionReason = null;

    public function __construct(Ride $ride, RideExpenseType $type, Money $amount, ?string $description, ?StoredFile $receipt, \DateTimeImmutable $declaredAt)
    {
        if ($amount->cents <= 0 || $amount->cents > self::MAX_AMOUNT_CENTS) {
            throw new \DomainException(\sprintf('Le montant d\'un frais doit être compris entre 0,01 € et %s.', Money::fromCents(self::MAX_AMOUNT_CENTS)->format()));
        }

        $description = null === $description ? '' : trim($description);
        $this->ride = $ride;
        $this->type = $type;
        $this->amountCents = $amount->cents;
        $this->description = '' === $description ? null : $description;
        $this->fileName = $receipt?->name;
        $this->originalFileName = $receipt?->originalName;
        $this->mimeType = $receipt?->mimeType;
        $this->declaredAt = $declaredAt;
    }

    public function approve(\DateTimeImmutable $at): void
    {
        $this->review($at);
        $this->status = RideExpenseStatus::Approved;
    }

    public function reject(string $reason, \DateTimeImmutable $at): void
    {
        $reason = trim($reason);
        if ('' === $reason) {
            throw new \DomainException('Indiquez le motif du refus.');
        }

        $this->review($at);
        $this->status = RideExpenseStatus::Rejected;
        $this->rejectionReason = $reason;
    }

    private function review(\DateTimeImmutable $at): void
    {
        if (RideExpenseStatus::Pending !== $this->status) {
            throw new \DomainException('Ce frais a déjà été examiné.');
        }

        $this->reviewedAt = $at;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRide(): Ride
    {
        return $this->ride;
    }

    public function getType(): RideExpenseType
    {
        return $this->type;
    }

    public function getAmount(): Money
    {
        return Money::fromCents($this->amountCents);
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function label(): string
    {
        return null === $this->description ? $this->type->label() : \sprintf('%s (%s)', $this->type->label(), $this->description);
    }

    public function getReceipt(): ?StoredFile
    {
        return null === $this->fileName ? null : new StoredFile($this->fileName, (string) $this->originalFileName, (string) $this->mimeType);
    }

    public function getStatus(): RideExpenseStatus
    {
        return $this->status;
    }

    public function isPending(): bool
    {
        return RideExpenseStatus::Pending === $this->status;
    }

    public function isApproved(): bool
    {
        return RideExpenseStatus::Approved === $this->status;
    }

    public function getDeclaredAt(): \DateTimeImmutable
    {
        return $this->declaredAt;
    }

    public function getReviewedAt(): ?\DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function getRejectionReason(): ?string
    {
        return $this->rejectionReason;
    }
}

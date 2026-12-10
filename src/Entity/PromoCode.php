<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PromoCodeRepository;
use App\Shared\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PromoCodeRepository::class)]
#[UniqueEntity('code', message: 'Ce code existe déjà.')]
#[Assert\Expression(
    '(this.getDiscountPercent() === null) !== (this.getDiscountCents() === null)',
    message: 'Indiquez soit un pourcentage, soit un montant de remise.',
)]
#[Assert\Expression(
    'this.getValidFrom() === null or this.getValidUntil() === null or this.getValidFrom() <= this.getValidUntil()',
    message: 'La fin de validité précède le début.',
)]
class PromoCode
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 30, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[A-Z0-9_-]{3,30}$/', message: 'De 3 à 30 lettres, chiffres, tirets ou soulignés.')]
    private ?string $code = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $description = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 1, max: 100)]
    private ?int $discountPercent = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    private ?int $discountCents = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validFrom = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    private ?int $maxUses = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $usesCount = 0;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    public function isUsableAt(\DateTimeImmutable $now): bool
    {
        $today = $now->setTime(0, 0);

        return $this->active
            && (null === $this->validFrom || $today >= $this->validFrom)
            && (null === $this->validUntil || $today <= $this->validUntil)
            && !$this->isExhausted();
    }

    public function isExhausted(): bool
    {
        return null !== $this->maxUses && $this->usesCount >= $this->maxUses;
    }

    public function discountOn(Money $price): Money
    {
        if (null !== $this->discountPercent) {
            return Money::fromCents((int) round($price->cents * $this->discountPercent / 100));
        }

        return Money::fromCents(min($this->discountCents ?? 0, $price->cents));
    }

    public function describeDiscount(): string
    {
        return null !== $this->discountPercent
            ? \sprintf('−%d %%', $this->discountPercent)
            : '−'.Money::fromCents($this->discountCents ?? 0)->format();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(?string $code): void
    {
        $this->code = null === $code ? null : self::normalize($code);
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getDiscountPercent(): ?int
    {
        return $this->discountPercent;
    }

    public function setDiscountPercent(?int $discountPercent): void
    {
        $this->discountPercent = $discountPercent;
    }

    public function getDiscountCents(): ?int
    {
        return $this->discountCents;
    }

    public function setDiscountCents(?int $discountCents): void
    {
        $this->discountCents = $discountCents;
    }

    public function getValidFrom(): ?\DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function setValidFrom(?\DateTimeImmutable $validFrom): void
    {
        $this->validFrom = $validFrom;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function setValidUntil(?\DateTimeImmutable $validUntil): void
    {
        $this->validUntil = $validUntil;
    }

    public function getMaxUses(): ?int
    {
        return $this->maxUses;
    }

    public function setMaxUses(?int $maxUses): void
    {
        $this->maxUses = $maxUses;
    }

    public function getUsesCount(): int
    {
        return $this->usesCount;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
    }

    public function __toString(): string
    {
        return (string) $this->code;
    }
}

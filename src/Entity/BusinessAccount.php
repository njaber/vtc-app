<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BusinessAccountRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BusinessAccountRepository::class)]
#[UniqueEntity('name', message: 'Un compte entreprise porte déjà ce nom.')]
class BusinessAccount
{
    public const int DEFAULT_PAYMENT_TERM_DAYS = 30;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $name = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    private ?string $billingEmail = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 500)]
    private ?string $billingAddress = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Regex('/^\d{3} ?\d{3} ?\d{3} ?\d{5}$/', message: 'Un SIRET compte 14 chiffres.')]
    private ?string $siret = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $vatNumber = null;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => self::DEFAULT_PAYMENT_TERM_DAYS])]
    #[Assert\Range(min: 0, max: 60, notInRangeMessage: 'Le délai de paiement est compris entre {{ min }} et {{ max }} jours (article L441-10 du Code de commerce).')]
    private int $paymentTermDays = self::DEFAULT_PAYMENT_TERM_DAYS;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): void
    {
        $this->name = null === $name ? null : trim($name);
    }

    public function getBillingEmail(): ?string
    {
        return $this->billingEmail;
    }

    public function setBillingEmail(?string $billingEmail): void
    {
        $this->billingEmail = null === $billingEmail ? null : mb_strtolower(trim($billingEmail));
    }

    public function getBillingAddress(): ?string
    {
        return $this->billingAddress;
    }

    public function setBillingAddress(?string $billingAddress): void
    {
        $this->billingAddress = $billingAddress;
    }

    public function getSiret(): ?string
    {
        return $this->siret;
    }

    public function setSiret(?string $siret): void
    {
        $this->siret = $siret;
    }

    public function getVatNumber(): ?string
    {
        return $this->vatNumber;
    }

    public function setVatNumber(?string $vatNumber): void
    {
        $this->vatNumber = null === $vatNumber ? null : mb_strtoupper(trim($vatNumber));
    }

    public function getPaymentTermDays(): int
    {
        return $this->paymentTermDays;
    }

    public function setPaymentTermDays(int $paymentTermDays): void
    {
        $this->paymentTermDays = $paymentTermDays;
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}

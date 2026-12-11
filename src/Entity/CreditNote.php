<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CreditNoteRepository;
use App\Shared\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CreditNoteRepository::class)]
class CreditNote
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    private string $number;

    #[ORM\OneToOne(mappedBy: 'creditNote')]
    private ?Invoice $invoice;

    #[ORM\Column(length: 255)]
    private string $billedName;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $billedCompany;

    #[ORM\Column(length: 180)]
    private string $billedEmail;

    #[ORM\Column(type: Types::TEXT)]
    private string $description;

    #[ORM\Column(type: Types::TEXT)]
    private string $reason;

    #[ORM\Column]
    private int $totalCents;

    #[ORM\Column(options: ['default' => 0])]
    private int $disbursementCents = 0;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $vatRate;

    #[ORM\Column]
    private \DateTimeImmutable $issuedAt;

    public function __construct(string $number, Invoice $invoice, string $reason, \DateTimeImmutable $issuedAt)
    {
        if ('' === trim($reason)) {
            throw new \InvalidArgumentException('Le motif de l\'avoir est obligatoire.');
        }

        $this->number = $number;
        $this->invoice = $invoice;
        $this->billedName = $invoice->getBilledName();
        $this->billedCompany = $invoice->getBilledCompany();
        $this->billedEmail = $invoice->getBilledEmail();
        $this->description = \sprintf('Annulation de la facture %s — %s', $invoice->getNumber(), $invoice->getDescription());
        $this->reason = trim($reason);
        $this->totalCents = $invoice->getTotalIncludingTax()->cents;
        $this->disbursementCents = $invoice->getDisbursements()->cents;
        $this->vatRate = $invoice->getVatRate();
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

    public function getInvoice(): Invoice
    {
        return $this->invoice ?? throw new \LogicException(\sprintf('L\'avoir %s n\'est rattaché à aucune facture.', $this->number));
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

    public function getReason(): string
    {
        return $this->reason;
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

    public function getDisbursements(): Money
    {
        return Money::fromCents($this->disbursementCents);
    }

    public function getTaxableTotal(): Money
    {
        return Money::fromCents($this->totalCents - $this->disbursementCents);
    }

    public function getTotalExcludingTax(): Money
    {
        return $this->getTaxableTotal()->excludingVat($this->vatRate);
    }

    public function getVatAmount(): Money
    {
        return $this->getTaxableTotal()->subtract($this->getTotalExcludingTax());
    }
}

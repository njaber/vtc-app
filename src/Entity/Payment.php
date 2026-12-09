<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PaymentRepository;
use App\Shared\Money;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: PaymentRepository::class)]
#[ORM\Index(columns: ['paid_at'])]
class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'payments')]
    #[ORM\JoinColumn(nullable: false)]
    private Invoice $invoice;

    #[ORM\Column]
    private int $amountCents;

    #[ORM\Column(length: 20, enumType: PaymentMethod::class)]
    private PaymentMethod $method;

    #[ORM\Column]
    private \DateTimeImmutable $paidAt;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $reference;

    #[ORM\Column]
    private \DateTimeImmutable $recordedAt;

    public function __construct(
        Invoice $invoice,
        Money $amount,
        PaymentMethod $method,
        \DateTimeImmutable $paidAt,
        ?string $reference,
        \DateTimeImmutable $recordedAt,
    ) {
        $this->invoice = $invoice;
        $this->amountCents = $amount->cents;
        $this->method = $method;
        $this->paidAt = $paidAt;
        $this->reference = $reference;
        $this->recordedAt = $recordedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInvoice(): Invoice
    {
        return $this->invoice;
    }

    public function getAmount(): Money
    {
        return Money::fromCents($this->amountCents);
    }

    public function getMethod(): PaymentMethod
    {
        return $this->method;
    }

    public function getPaidAt(): \DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function getRecordedAt(): \DateTimeImmutable
    {
        return $this->recordedAt;
    }
}

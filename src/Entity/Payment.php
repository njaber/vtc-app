<?php

declare(strict_types=1);

namespace App\Entity;

use App\Billing\InvalidPayment;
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

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $refundedAt = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $refundReference = null;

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

    public function refund(\DateTimeImmutable $at, ?string $reference): void
    {
        if (null !== $this->refundedAt || !$this->invoice->isCancelled()) {
            throw InvalidPayment::notRefundable($this);
        }

        $this->refundedAt = $at;
        $this->refundReference = $reference;
    }

    public function isRefunded(): bool
    {
        return null !== $this->refundedAt;
    }

    public function getRefundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function getRefundReference(): ?string
    {
        return $this->refundReference;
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

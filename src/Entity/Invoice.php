<?php

declare(strict_types=1);

namespace App\Entity;

use App\Billing\InvalidPayment;
use App\Repository\InvoiceRepository;
use App\Shared\Money;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: InvoiceRepository::class)]
class Invoice
{
    public const int MAX_REMINDERS = 3;
    public const string REMINDER_INTERVAL = '+15 days';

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

    #[ORM\Column(options: ['default' => 0])]
    private int $paidCents = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $reminderCount = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastReminderAt = null;

    #[ORM\OneToOne(inversedBy: 'invoice', cascade: ['persist'])]
    #[ORM\JoinColumn(unique: true)]
    private ?CreditNote $creditNote = null;

    /** @var Collection<int, Payment> */
    #[ORM\OneToMany(targetEntity: Payment::class, mappedBy: 'invoice', cascade: ['persist'])]
    #[ORM\OrderBy(['paidAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $payments;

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
        $this->payments = new ArrayCollection();
    }

    public function recordPayment(
        Money $amount,
        PaymentMethod $method,
        \DateTimeImmutable $paidAt,
        ?string $reference,
        \DateTimeImmutable $recordedAt,
    ): Payment {
        if (null !== $this->creditNote) {
            throw InvalidPayment::invoiceCancelled($this->creditNote);
        }
        if (0 === $amount->cents) {
            throw InvalidPayment::notPositive();
        }
        if ($amount->cents > $this->getBalance()->cents) {
            throw InvalidPayment::exceedsBalance($this->getBalance());
        }

        $payment = new Payment($this, $amount, $method, $paidAt, $reference, $recordedAt);
        $this->payments->add($payment);
        $this->paidCents += $amount->cents;

        return $payment;
    }

    public function cancel(string $creditNoteNumber, string $reason, \DateTimeImmutable $at): CreditNote
    {
        if (null !== $this->creditNote) {
            throw new \DomainException(\sprintf('La facture %s est déjà annulée par l\'avoir %s.', $this->number, $this->creditNote->getNumber()));
        }

        return $this->creditNote = new CreditNote($creditNoteNumber, $this, $reason, $at);
    }

    public function getCreditNote(): ?CreditNote
    {
        return $this->creditNote;
    }

    public function isCancelled(): bool
    {
        return null !== $this->creditNote;
    }

    public function getAmountToRefund(): Money
    {
        $toRefund = Money::zero();
        if (null === $this->creditNote) {
            return $toRefund;
        }

        foreach ($this->payments as $payment) {
            if (!$payment->isRefunded()) {
                $toRefund = $toRefund->add($payment->getAmount());
            }
        }

        return $toRefund;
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
        return Money::fromCents($this->totalCents)->excludingVat($this->vatRate);
    }

    public function getVatAmount(): Money
    {
        return $this->getTotalIncludingTax()->subtract($this->getTotalExcludingTax());
    }

    public function getAmountPaid(): Money
    {
        return Money::fromCents($this->paidCents);
    }

    public function getBalance(): Money
    {
        if (null !== $this->creditNote) {
            return Money::zero();
        }

        return $this->getTotalIncludingTax()->subtract($this->getAmountPaid());
    }

    public function isDueForReminder(\DateTimeImmutable $now): bool
    {
        if (null !== $this->creditNote || $this->paidCents >= $this->totalCents || $this->reminderCount >= self::MAX_REMINDERS) {
            return false;
        }

        $last = $this->lastReminderAt ?? $this->issuedAt;

        return $last->modify(self::REMINDER_INTERVAL) <= $now;
    }

    public function recordReminder(\DateTimeImmutable $at): void
    {
        if (!$this->isDueForReminder($at)) {
            throw new \LogicException(\sprintf('La facture %s n\'a pas à être relancée.', $this->number));
        }

        ++$this->reminderCount;
        $this->lastReminderAt = $at;
    }

    public function getReminderCount(): int
    {
        return $this->reminderCount;
    }

    public function getLastReminderAt(): ?\DateTimeImmutable
    {
        return $this->lastReminderAt;
    }

    public function getPaymentStatus(): InvoicePaymentStatus
    {
        return match (true) {
            null !== $this->creditNote => InvoicePaymentStatus::Cancelled,
            0 === $this->paidCents => InvoicePaymentStatus::Unpaid,
            $this->paidCents < $this->totalCents => InvoicePaymentStatus::PartiallyPaid,
            default => InvoicePaymentStatus::Paid,
        };
    }

    /** @return Collection<int, Payment> */
    public function getPayments(): Collection
    {
        return $this->payments;
    }
}

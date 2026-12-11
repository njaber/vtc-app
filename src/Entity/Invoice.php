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

    #[ORM\ManyToOne]
    private ?Customer $customer;

    #[ORM\ManyToOne]
    private ?BusinessAccount $businessAccount;

    /** @var Collection<int, Ride> */
    #[ORM\OneToMany(targetEntity: Ride::class, mappedBy: 'invoice')]
    #[ORM\OrderBy(['pickupAt' => \SortDirection::Ascending])]
    private Collection $rides;

    #[ORM\Column(length: 255)]
    private string $billedName;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $billedCompany;

    #[ORM\Column(length: 180)]
    private string $billedEmail;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $billedAddress;

    #[ORM\Column(type: Types::TEXT)]
    private string $description;

    /** @var list<array{reference: string, description: string, amountCents: int, disbursement?: bool}> */
    #[ORM\Column(type: Types::JSON)]
    private array $lines;

    #[ORM\Column]
    private int $totalCents;

    #[ORM\Column(options: ['default' => 0])]
    private int $disbursementCents = 0;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $vatRate;

    #[ORM\Column]
    private \DateTimeImmutable $issuedAt;

    #[ORM\Column]
    private \DateTimeImmutable $dueAt;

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
    #[ORM\OrderBy(['paidAt' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $payments;

    /**
     * @param non-empty-list<Ride> $rides
     */
    private function __construct(
        string $number,
        array $rides,
        ?Customer $customer,
        ?BusinessAccount $businessAccount,
        string $description,
        int $vatRate,
        \DateTimeImmutable $issuedAt,
        int $paymentTermDays,
    ) {
        if ($vatRate < 0 || $vatRate > 100) {
            throw new \InvalidArgumentException('Taux de TVA invalide.');
        }

        $this->number = $number;
        $this->customer = $customer;
        $this->businessAccount = $businessAccount;
        $this->description = $description;
        $this->vatRate = $vatRate;
        $this->issuedAt = $issuedAt;
        $this->dueAt = $issuedAt->modify(\sprintf('+%d days', $paymentTermDays));
        $this->rides = new ArrayCollection();
        $this->payments = new ArrayCollection();
        $this->lines = [];
        $this->totalCents = 0;

        foreach ($rides as $ride) {
            $ride->attachToInvoice($this);
            $this->rides->add($ride);
            if ($ride->isChargedWithoutService()) {
                $this->lines[] = ['reference' => $ride->getReference(), 'description' => self::describe($ride), 'amountCents' => $ride->getCancellationFee()->cents];
            } else {
                $this->lines[] = ['reference' => $ride->getReference(), 'description' => self::describe($ride), 'amountCents' => $ride->getFare()->cents];
                $waiting = $ride->getWaitingTime();
                if (null !== $waiting && $waiting->charge->cents > 0) {
                    $this->lines[] = ['reference' => $ride->getReference(), 'description' => $waiting->label(), 'amountCents' => $waiting->charge->cents];
                }
            }
            $this->totalCents += $ride->getBillableAmount()->cents;

            foreach ($ride->getApprovedExpenses() as $expense) {
                $this->lines[] = ['reference' => $ride->getReference(), 'description' => 'Débours : '.mb_lcfirst($expense->label()), 'amountCents' => $expense->getAmount()->cents, 'disbursement' => true];
                $this->disbursementCents += $expense->getAmount()->cents;
                $this->totalCents += $expense->getAmount()->cents;
            }
        }

        if (null !== $businessAccount) {
            $this->billedName = (string) $businessAccount->getName();
            $this->billedCompany = null;
            $this->billedEmail = (string) $businessAccount->getBillingEmail();
            $this->billedAddress = $businessAccount->getBillingAddress();
        } else {
            $billed = $customer ?? $rides[0]->getCustomer();
            $this->billedName = $billed->getFullName();
            $this->billedCompany = $billed->getCompany();
            $this->billedEmail = (string) $billed->getEmail();
            $this->billedAddress = null;
        }
    }

    public static function forRide(string $number, Ride $ride, int $vatRate, \DateTimeImmutable $issuedAt): self
    {
        return new self($number, [$ride], $ride->getCustomer(), null, self::describe($ride), $vatRate, $issuedAt, 0);
    }

    /**
     * @param list<Ride> $rides
     */
    public static function forBusinessAccount(string $number, BusinessAccount $account, array $rides, string $period, int $vatRate, \DateTimeImmutable $issuedAt): self
    {
        if ([] === $rides) {
            throw new \DomainException('Aucune course à facturer.');
        }
        foreach ($rides as $ride) {
            if ($ride->getCustomer()->getBusinessAccount() !== $account) {
                throw new \DomainException(\sprintf('La course %s n\'appartient pas au compte %s.', $ride->getReference(), $account->getName()));
            }
        }

        $description = \sprintf('Courses de %s (%d course%s)', $period, \count($rides), \count($rides) > 1 ? 's' : '');

        return new self($number, $rides, null, $account, $description, $vatRate, $issuedAt, $account->getPaymentTermDays());
    }

    private static function describe(Ride $ride): string
    {
        if ($ride->isChargedWithoutService()) {
            return \sprintf(
                '%s : course %s du %s, %s → %s (prix de la course %s)',
                $ride->getFeeLabel(),
                $ride->getReference(),
                $ride->getPickupAt()->format('d/m/Y H:i'),
                $ride->getPickupAddress(),
                $ride->getDropoffAddress(),
                $ride->getPrice()->format(),
            );
        }

        $description = \sprintf(
            'Course %s du %s : %s → %s (%s km)',
            $ride->getReference(),
            $ride->getPickupAt()->format('d/m/Y H:i'),
            $ride->getPickupAddress(),
            $ride->getDropoffAddress(),
            number_format($ride->getDistanceKm(), 1, ',', ''),
        );

        if ([] !== $ride->getStops()) {
            $description .= \sprintf(' — via %s', implode(', ', $ride->getStops()));
        }

        if (null !== $ride->getTimeSurcharge()) {
            $description .= ' — '.mb_lcfirst($ride->getTimeSurcharge()->label());
        }
        if ($ride->getDiscount()->cents > 0) {
            $description .= \sprintf(
                ' — prix %s, remise %s −%s',
                $ride->getListPrice()->format(),
                $ride->getPromoCode()?->getCode() ?? '',
                $ride->getDiscount()->format(),
            );
        }

        return $description;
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

    /** @return Collection<int, Ride> */
    public function getRides(): Collection
    {
        return $this->rides;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function getBusinessAccount(): ?BusinessAccount
    {
        return $this->businessAccount;
    }

    public function getBilledAddress(): ?string
    {
        return $this->billedAddress;
    }

    /**
     * @return list<array{reference: string, description: string, amount: Money, disbursement: bool}>
     */
    public function getLines(): array
    {
        return array_map(static fn (array $line) => [
            'reference' => $line['reference'],
            'description' => $line['description'],
            'amount' => Money::fromCents($line['amountCents']),
            'disbursement' => $line['disbursement'] ?? false,
        ], $this->lines);
    }

    public function getDueAt(): \DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function isDueOnReceipt(): bool
    {
        return $this->dueAt <= $this->issuedAt;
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

        $last = $this->lastReminderAt ?? $this->dueAt;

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

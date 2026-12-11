<?php

declare(strict_types=1);

namespace App\Entity;

use App\Booking\InvalidRideTransition;
use App\Compliance\StoredFile;
use App\Pricing\AppliedSurcharge;
use App\Pricing\TimeSurcharge;
use App\Pricing\Trip;
use App\Pricing\WaitingTime;
use App\Rating\InvalidRating;
use App\Rating\RideRating;
use App\Repository\RideRepository;
use App\Shared\Money;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RideRepository::class)]
#[ORM\Index(columns: ['status'])]
#[ORM\Index(columns: ['pickup_at'])]
class Ride
{
    public const string RATING_REQUEST_DELAY = '-20 hours';
    public const string RATING_REQUEST_LIMIT = '-7 days';
    public const int MAX_EXPENSES = 10;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'rides')]
    #[ORM\JoinColumn(nullable: false)]
    private Customer $customer;

    #[ORM\ManyToOne]
    private ?Driver $driver = null;

    #[ORM\Column(length: 20, enumType: VehicleCategory::class)]
    private VehicleCategory $vehicleCategory;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Vehicle $vehicle = null;

    #[ORM\Column(length: 255)]
    private string $pickupAddress;

    #[ORM\Column(length: 255)]
    private string $dropoffAddress;

    #[ORM\Column]
    private \DateTimeImmutable $pickupAt;

    #[ORM\Column(type: Types::DECIMAL, precision: 7, scale: 2)]
    private string $distanceKm;

    #[ORM\Column]
    private bool $toAirport;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $passengers;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes;

    #[ORM\Column]
    private int $priceCents;

    #[ORM\Column(length: 20, enumType: RideStatus::class)]
    private RideStatus $status = RideStatus::Booked;

    #[ORM\Column]
    private \DateTimeImmutable $bookedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reminderSentAt = null;

    #[ORM\ManyToOne(inversedBy: 'rides')]
    private ?Invoice $invoice = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $ratingStars = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $ratingComment = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $ratedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $ratingRequestedAt = null;

    #[ORM\ManyToOne]
    private ?PromoCode $promoCode = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $discountCents = 0;

    #[ORM\ManyToOne]
    private ?RideSeries $series = null;

    #[ORM\Column(length: 10, nullable: true, enumType: TimeSurcharge::class)]
    private ?TimeSurcharge $timeSurcharge = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $timeSurchargePercent = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    private array $stops = [];

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $waitingMinutes = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $billedWaitingMinutes = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $waitingCents = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $cancellationFeeCents = 0;

    /** @var Collection<int, RideExpense> */
    #[ORM\OneToMany(targetEntity: RideExpense::class, mappedBy: 'ride', cascade: ['persist'])]
    #[ORM\OrderBy(['declaredAt' => \SortDirection::Ascending, 'id' => \SortDirection::Ascending])]
    private Collection $expenses;

    /**
     * @param list<string> $stops
     */
    public function __construct(
        Customer $customer,
        string $pickupAddress,
        string $dropoffAddress,
        \DateTimeImmutable $pickupAt,
        Trip $trip,
        Money $price,
        \DateTimeImmutable $bookedAt,
        int $passengers = 1,
        ?string $notes = null,
        ?PromoCode $promoCode = null,
        ?AppliedSurcharge $surcharge = null,
        ?RideSeries $series = null,
        array $stops = [],
    ) {
        if (\count($stops) !== $trip->stops) {
            throw new \InvalidArgumentException('Le nombre d\'arrêts ne correspond pas au trajet tarifé.');
        }

        $this->stops = $stops;
        $this->expenses = new ArrayCollection();
        $this->series = $series;
        $this->timeSurcharge = $surcharge?->kind;
        $this->timeSurchargePercent = $surcharge?->percent;
        $discount = $promoCode?->discountOn($price) ?? Money::zero();

        $this->customer = $customer;
        $this->pickupAddress = $pickupAddress;
        $this->dropoffAddress = $dropoffAddress;
        $this->pickupAt = $pickupAt;
        $this->distanceKm = number_format($trip->distanceKm, 2, '.', '');
        $this->toAirport = $trip->toAirport;
        $this->vehicleCategory = $trip->category;
        $this->priceCents = $price->subtract($discount)->cents;
        $this->discountCents = $discount->cents;
        $this->promoCode = $promoCode;
        $this->bookedAt = $bookedAt;
        $this->passengers = $passengers;
        $this->notes = $notes;
    }

    public function assign(Driver $driver): void
    {
        if (!$driver->isActive()) {
            throw InvalidRideTransition::inactiveDriver();
        }
        $vehicle = $driver->getVehicle() ?? throw InvalidRideTransition::driverWithoutVehicle();
        if ($vehicle->getCategory() !== $this->vehicleCategory) {
            throw InvalidRideTransition::vehicleMismatch($this->vehicleCategory);
        }
        $issues = $driver->documentIssuesOn($this->pickupAt);
        if ([] !== $issues) {
            throw InvalidRideTransition::invalidDocuments($issues);
        }
        $vehicleIssues = $vehicle->serviceIssuesOn($this->pickupAt);
        if ([] !== $vehicleIssues) {
            throw InvalidRideTransition::vehicleUnavailable($vehicleIssues);
        }

        $this->driver = $driver;
        $this->vehicle = $vehicle;
        $this->status = RideStatus::Assigned;
    }

    public function start(\DateTimeImmutable $at): void
    {
        $this->status = RideStatus::InProgress;
        $this->startedAt = $at;
    }

    public function complete(\DateTimeImmutable $at, ?WaitingTime $waiting = null): void
    {
        $this->status = RideStatus::Completed;
        $this->completedAt = $at;

        if (null !== $waiting) {
            $this->waitingMinutes = $waiting->minutes;
            $this->billedWaitingMinutes = $waiting->billedMinutes;
            $this->waitingCents = $waiting->charge->cents;
            $this->priceCents += $waiting->charge->cents;
        }
    }

    public function cancel(\DateTimeImmutable $at, ?Money $fee = null): void
    {
        $this->status = RideStatus::Cancelled;
        $this->cancelledAt = $at;
        $this->cancellationFeeCents = $fee->cents ?? 0;
    }

    public function markNoShow(\DateTimeImmutable $at, Money $fee): void
    {
        $this->status = RideStatus::NoShow;
        $this->cancelledAt = $at;
        $this->cancellationFeeCents = $fee->cents;
    }

    public function getCancellationFee(): Money
    {
        return Money::fromCents($this->cancellationFeeCents);
    }

    public function isChargedWithoutService(): bool
    {
        return \in_array($this->status, [RideStatus::Cancelled, RideStatus::NoShow], true) && $this->cancellationFeeCents > 0;
    }

    public function isBillable(): bool
    {
        return RideStatus::Completed === $this->status || $this->isChargedWithoutService();
    }

    public function getBillableAmount(): Money
    {
        return match (true) {
            RideStatus::Completed === $this->status => $this->getPrice(),
            $this->isChargedWithoutService() => $this->getCancellationFee(),
            default => Money::zero(),
        };
    }

    public function getFeeLabel(): string
    {
        return RideStatus::NoShow === $this->status ? 'Client absent' : 'Frais d\'annulation tardive';
    }

    public function getEndedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt ?? $this->cancelledAt;
    }

    public function canReceiveExpenses(): bool
    {
        return \in_array($this->status, [RideStatus::InProgress, RideStatus::Completed], true)
            && null === $this->invoice
            && $this->expenses->count() < self::MAX_EXPENSES;
    }

    public function declareExpense(RideExpenseType $type, Money $amount, ?string $description, ?StoredFile $receipt, \DateTimeImmutable $at): RideExpense
    {
        if (!\in_array($this->status, [RideStatus::InProgress, RideStatus::Completed], true)) {
            throw new \DomainException('Les frais se déclarent pendant ou après la course.');
        }
        if (null !== $this->invoice) {
            throw new \DomainException(\sprintf('La course %s est déjà facturée.', $this->getReference()));
        }
        if ($this->expenses->count() >= self::MAX_EXPENSES) {
            throw new \DomainException(\sprintf('Au plus %d frais par course.', self::MAX_EXPENSES));
        }

        $expense = new RideExpense($this, $type, $amount, $description, $receipt, $at);
        $this->expenses->add($expense);

        return $expense;
    }

    /** @return Collection<int, RideExpense> */
    public function getExpenses(): Collection
    {
        return $this->expenses;
    }

    public function hasPendingExpenses(): bool
    {
        return $this->expenses->exists(static fn (int $key, RideExpense $expense) => $expense->isPending());
    }

    /**
     * @return list<RideExpense>
     */
    public function getApprovedExpenses(): array
    {
        return array_values($this->expenses->filter(static fn (RideExpense $expense) => $expense->isApproved())->toArray());
    }

    public function getApprovedExpensesTotal(): Money
    {
        return array_reduce($this->getApprovedExpenses(), static fn (Money $total, RideExpense $expense) => $total->add($expense->getAmount()), Money::zero());
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getReference(): string
    {
        return \sprintf('C-%06d', $this->id);
    }

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    public function getDriver(): ?Driver
    {
        return $this->driver;
    }

    public function getVehicleCategory(): VehicleCategory
    {
        return $this->vehicleCategory;
    }

    public function getVehicle(): ?Vehicle
    {
        return $this->vehicle;
    }

    public function getPickupAddress(): string
    {
        return $this->pickupAddress;
    }

    public function getDropoffAddress(): string
    {
        return $this->dropoffAddress;
    }

    public function getPickupAt(): \DateTimeImmutable
    {
        return $this->pickupAt;
    }

    public function getDistanceKm(): float
    {
        return (float) $this->distanceKm;
    }

    public function isToAirport(): bool
    {
        return $this->toAirport;
    }

    public function getPassengers(): int
    {
        return $this->passengers;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getPrice(): Money
    {
        return Money::fromCents($this->priceCents);
    }

    public function getFare(): Money
    {
        return Money::fromCents($this->priceCents - $this->waitingCents);
    }

    public function getListPrice(): Money
    {
        return $this->getFare()->add($this->getDiscount());
    }

    /**
     * @return list<string>
     */
    public function getStops(): array
    {
        return $this->stops;
    }

    public function getWaitingTime(): ?WaitingTime
    {
        return null === $this->waitingMinutes
            ? null
            : new WaitingTime($this->waitingMinutes, (int) $this->billedWaitingMinutes, Money::fromCents($this->waitingCents));
    }

    public function getDiscount(): Money
    {
        return Money::fromCents($this->discountCents);
    }

    public function getTimeSurcharge(): ?AppliedSurcharge
    {
        return null === $this->timeSurcharge || null === $this->timeSurchargePercent
            ? null
            : new AppliedSurcharge($this->timeSurcharge, $this->timeSurchargePercent);
    }

    public function getSeries(): ?RideSeries
    {
        return $this->series;
    }

    public function getPromoCode(): ?PromoCode
    {
        return $this->promoCode;
    }

    public function getStatus(): RideStatus
    {
        return $this->status;
    }

    public function getBookedAt(): \DateTimeImmutable
    {
        return $this->bookedAt;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function needsReminder(\DateTimeImmutable $now): bool
    {
        return null === $this->reminderSentAt
            && \in_array($this->status, [RideStatus::Booked, RideStatus::Assigned], true)
            && $this->pickupAt > $now;
    }

    public function markReminderSent(\DateTimeImmutable $at): void
    {
        $this->reminderSentAt ??= $at;
    }

    public function getReminderSentAt(): ?\DateTimeImmutable
    {
        return $this->reminderSentAt;
    }

    public function attachToInvoice(Invoice $invoice): void
    {
        if (!$this->isBillable()) {
            throw new \DomainException(\sprintf('La course %s n\'est pas terminée : elle ne peut pas être facturée.', $this->getReference()));
        }
        if ($this->hasPendingExpenses()) {
            throw new \DomainException(\sprintf('La course %s a des frais à valider.', $this->getReference()));
        }
        if (null !== $this->invoice && $this->invoice !== $invoice) {
            throw new \DomainException(\sprintf('La course %s est déjà facturée (%s).', $this->getReference(), $this->invoice->getNumber()));
        }

        $this->invoice = $invoice;
    }

    public function getInvoice(): ?Invoice
    {
        return $this->invoice;
    }

    public function rate(RideRating $rating): void
    {
        if (RideStatus::Completed !== $this->status) {
            throw InvalidRating::notCompleted();
        }
        if (null !== $this->ratedAt) {
            throw InvalidRating::alreadyRated();
        }

        $comment = null === $rating->comment ? '' : trim($rating->comment);
        $this->ratingStars = $rating->stars;
        $this->ratingComment = '' === $comment ? null : $comment;
        $this->ratedAt = $rating->ratedAt;
    }

    public function canBeRated(): bool
    {
        return RideStatus::Completed === $this->status && null === $this->ratedAt;
    }

    public function getRating(): ?RideRating
    {
        return null === $this->ratingStars || null === $this->ratedAt ? null : new RideRating($this->ratingStars, $this->ratingComment, $this->ratedAt);
    }

    public function needsRatingRequest(\DateTimeImmutable $now): bool
    {
        return $this->canBeRated()
            && null === $this->ratingRequestedAt
            && null !== $this->completedAt
            && $this->completedAt <= $now->modify(self::RATING_REQUEST_DELAY)
            && $this->completedAt > $now->modify(self::RATING_REQUEST_LIMIT);
    }

    public function markRatingRequested(\DateTimeImmutable $at): void
    {
        $this->ratingRequestedAt ??= $at;
    }

    public function getRatingRequestedAt(): ?\DateTimeImmutable
    {
        return $this->ratingRequestedAt;
    }
}

<?php

declare(strict_types=1);

namespace App\Entity;

use App\Booking\InvalidRideTransition;
use App\Pricing\Trip;
use App\Repository\RideRepository;
use App\Shared\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RideRepository::class)]
#[ORM\Index(columns: ['status'])]
#[ORM\Index(columns: ['pickup_at'])]
class Ride
{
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

    #[ORM\OneToOne(mappedBy: 'ride')]
    private ?Invoice $invoice = null;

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
    ) {
        $this->customer = $customer;
        $this->pickupAddress = $pickupAddress;
        $this->dropoffAddress = $dropoffAddress;
        $this->pickupAt = $pickupAt;
        $this->distanceKm = number_format($trip->distanceKm, 2, '.', '');
        $this->toAirport = $trip->toAirport;
        $this->vehicleCategory = $trip->category;
        $this->priceCents = $price->cents;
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

        $this->driver = $driver;
        $this->vehicle = $vehicle;
        $this->status = RideStatus::Assigned;
    }

    public function start(\DateTimeImmutable $at): void
    {
        $this->status = RideStatus::InProgress;
        $this->startedAt = $at;
    }

    public function complete(\DateTimeImmutable $at): void
    {
        $this->status = RideStatus::Completed;
        $this->completedAt = $at;
    }

    public function cancel(\DateTimeImmutable $at): void
    {
        $this->status = RideStatus::Cancelled;
        $this->cancelledAt = $at;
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

    public function getInvoice(): ?Invoice
    {
        return $this->invoice;
    }
}

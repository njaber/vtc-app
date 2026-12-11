<?php

declare(strict_types=1);

namespace App\Entity;

use App\Pricing\AppliedSurcharge;
use App\Pricing\TimeSurcharge;
use App\Pricing\Trip;
use App\Quoting\InvalidQuoteResponse;
use App\Quoting\Prospect;
use App\Repository\QuoteRepository;
use App\Shared\Money;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: QuoteRepository::class)]
#[ORM\Index(columns: ['status', 'valid_until'])]
class Quote
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    private string $number;

    #[ORM\Column(length: 20, enumType: QuoteStatus::class)]
    private QuoteStatus $status = QuoteStatus::Sent;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Customer $customer;

    #[ORM\Column(length: 100)]
    private string $firstName;

    #[ORM\Column(length: 100)]
    private string $lastName;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column(length: 30)]
    private string $phone;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $company;

    #[ORM\Column(length: 255)]
    private string $pickupAddress;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $stops;

    #[ORM\Column(length: 255)]
    private string $dropoffAddress;

    #[ORM\Column]
    private \DateTimeImmutable $pickupAt;

    #[ORM\Column(type: Types::DECIMAL, precision: 7, scale: 2)]
    private string $distanceKm;

    #[ORM\Column]
    private bool $toAirport;

    #[ORM\Column(length: 20, enumType: VehicleCategory::class)]
    private VehicleCategory $vehicleCategory;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $passengers;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes;

    #[ORM\Column]
    private int $priceCents;

    #[ORM\Column(length: 10, nullable: true, enumType: TimeSurcharge::class)]
    private ?TimeSurcharge $timeSurcharge;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $timeSurchargePercent;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $vatRate;

    #[ORM\Column]
    private \DateTimeImmutable $issuedAt;

    #[ORM\Column]
    private \DateTimeImmutable $validUntil;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(unique: true, onDelete: 'SET NULL')]
    private ?Ride $ride = null;

    /**
     * @param list<string> $stops
     */
    public function __construct(
        string $number,
        Prospect $prospect,
        ?Customer $customer,
        string $pickupAddress,
        array $stops,
        string $dropoffAddress,
        \DateTimeImmutable $pickupAt,
        Trip $trip,
        Money $price,
        ?AppliedSurcharge $surcharge,
        int $passengers,
        ?string $notes,
        int $vatRate,
        \DateTimeImmutable $issuedAt,
        \DateTimeImmutable $validUntil,
    ) {
        if (\count($stops) !== $trip->stops) {
            throw new \InvalidArgumentException('Le nombre d\'arrêts ne correspond pas au trajet tarifé.');
        }
        if ($validUntil <= $issuedAt || $validUntil > $pickupAt) {
            throw new \DomainException('Un devis doit rester valable après son émission et au plus jusqu\'à la prise en charge.');
        }

        $this->number = $number;
        $this->customer = $customer;
        $this->firstName = $prospect->firstName;
        $this->lastName = $prospect->lastName;
        $this->email = mb_strtolower(trim($prospect->email));
        $this->phone = $prospect->phone;
        $this->company = $prospect->company;
        $this->pickupAddress = $pickupAddress;
        $this->stops = $stops;
        $this->dropoffAddress = $dropoffAddress;
        $this->pickupAt = $pickupAt;
        $this->distanceKm = number_format($trip->distanceKm, 2, '.', '');
        $this->toAirport = $trip->toAirport;
        $this->vehicleCategory = $trip->category;
        $this->priceCents = $price->cents;
        $this->timeSurcharge = $surcharge?->kind;
        $this->timeSurchargePercent = $surcharge?->percent;
        $this->passengers = $passengers;
        $this->notes = $notes;
        $this->vatRate = $vatRate;
        $this->issuedAt = $issuedAt;
        $this->validUntil = $validUntil;
    }

    public function isOpen(\DateTimeImmutable $now): bool
    {
        return QuoteStatus::Sent === $this->status && $now <= $this->validUntil;
    }

    public function accept(Ride $ride, \DateTimeImmutable $at): void
    {
        $this->ensureOpen($at);
        $this->ride = $ride;
        $this->close(QuoteStatus::Accepted, $at);
    }

    public function decline(\DateTimeImmutable $at): void
    {
        $this->ensureOpen($at);
        $this->close(QuoteStatus::Declined, $at);
    }

    public function cancel(\DateTimeImmutable $at): void
    {
        if (QuoteStatus::Sent !== $this->status) {
            throw InvalidQuoteResponse::closed($this->status);
        }
        $this->close(QuoteStatus::Cancelled, $at);
    }

    public function expire(\DateTimeImmutable $now): bool
    {
        if (QuoteStatus::Sent !== $this->status || $now <= $this->validUntil) {
            return false;
        }
        $this->close(QuoteStatus::Expired, $this->validUntil);

        return true;
    }

    public function statusOn(\DateTimeImmutable $now): QuoteStatus
    {
        return QuoteStatus::Sent === $this->status && $now > $this->validUntil ? QuoteStatus::Expired : $this->status;
    }

    public function ensureOpen(\DateTimeImmutable $at): void
    {
        if (QuoteStatus::Sent !== $this->status) {
            throw InvalidQuoteResponse::closed($this->status);
        }
        if ($at > $this->validUntil) {
            throw InvalidQuoteResponse::expired($this->validUntil);
        }
    }

    private function close(QuoteStatus $status, \DateTimeImmutable $at): void
    {
        $this->status = $status;
        $this->closedAt = $at;
    }

    public function getTrip(): Trip
    {
        return new Trip((float) $this->distanceKm, $this->toAirport, $this->vehicleCategory, $this->pickupAt, \count($this->stops));
    }

    public function getProspect(): Prospect
    {
        return new Prospect($this->firstName, $this->lastName, $this->email, $this->phone, $this->company);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function getStatus(): QuoteStatus
    {
        return $this->status;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function getFullName(): string
    {
        return $this->getProspect()->fullName();
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    public function getCompany(): ?string
    {
        return $this->company;
    }

    public function getPickupAddress(): string
    {
        return $this->pickupAddress;
    }

    /**
     * @return list<string>
     */
    public function getStops(): array
    {
        return $this->stops;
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

    public function getVehicleCategory(): VehicleCategory
    {
        return $this->vehicleCategory;
    }

    public function getPassengers(): int
    {
        return $this->passengers;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getTimeSurcharge(): ?AppliedSurcharge
    {
        return null === $this->timeSurcharge || null === $this->timeSurchargePercent
            ? null
            : new AppliedSurcharge($this->timeSurcharge, $this->timeSurchargePercent);
    }

    public function getVatRate(): int
    {
        return $this->vatRate;
    }

    public function getTotalIncludingTax(): Money
    {
        return Money::fromCents($this->priceCents);
    }

    public function getTotalExcludingTax(): Money
    {
        return $this->getTotalIncludingTax()->excludingVat($this->vatRate);
    }

    public function getVatAmount(): Money
    {
        return $this->getTotalIncludingTax()->subtract($this->getTotalExcludingTax());
    }

    public function getIssuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getValidUntil(): \DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function getRide(): ?Ride
    {
        return $this->ride;
    }
}

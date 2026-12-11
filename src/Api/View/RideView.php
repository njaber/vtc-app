<?php

declare(strict_types=1);

namespace App\Api\View;

use App\Entity\Ride;

final readonly class RideView
{
    /**
     * @param list<string> $stops
     */
    private function __construct(
        public int $id,
        public string $reference,
        public string $status,
        public string $statusLabel,
        public string $customer,
        public string $pickupAddress,
        public array $stops,
        public string $dropoffAddress,
        public \DateTimeImmutable $pickupAt,
        public float $distanceKm,
        public bool $toAirport,
        public string $vehicleCategory,
        public string $vehicleCategoryLabel,
        public int $passengers,
        public ?string $notes,
        public MoneyView $price,
        public MoneyView $listPrice,
        public ?string $promoCode,
        public ?string $surcharge,
        public ?string $waiting,
        public ?MoneyView $cancellationFee,
        public ?DriverView $driver,
        public ?InvoiceView $invoice,
        public ?RatingView $rating,
        public bool $cancellable,
        public bool $ratable,
    ) {
    }

    public static function of(Ride $ride, bool $cancellable, bool $ratable = false): self
    {
        $driver = $ride->getDriver();
        $invoice = $ride->getInvoice();
        $rating = $ride->getRating();

        return new self(
            (int) $ride->getId(),
            $ride->getReference(),
            $ride->getStatus()->value,
            $ride->getStatus()->label(),
            $ride->getCustomer()->getFullName(),
            $ride->getPickupAddress(),
            $ride->getStops(),
            $ride->getDropoffAddress(),
            $ride->getPickupAt(),
            $ride->getDistanceKm(),
            $ride->isToAirport(),
            $ride->getVehicleCategory()->value,
            $ride->getVehicleCategory()->label(),
            $ride->getPassengers(),
            $ride->getNotes(),
            MoneyView::of($ride->getPrice()),
            MoneyView::of($ride->getListPrice()),
            $ride->getPromoCode()?->getCode(),
            $ride->getTimeSurcharge()?->label(),
            $ride->getWaitingTime()?->label(),
            $ride->isChargedWithoutService() ? MoneyView::of($ride->getCancellationFee()) : null,
            null === $driver ? null : DriverView::of($driver, $ride->getVehicle()),
            null === $invoice ? null : InvoiceView::of($invoice),
            null === $rating ? null : RatingView::of($rating),
            $cancellable,
            $ratable,
        );
    }
}

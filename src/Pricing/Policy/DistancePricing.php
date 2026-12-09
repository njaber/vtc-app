<?php

declare(strict_types=1);

namespace App\Pricing\Policy;

use App\Pricing\Trip;
use App\Shared\Money;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsTaggedItem(priority: 0)]
final readonly class DistancePricing implements PricingPolicy
{
    public function __construct(
        #[Autowire(env: 'float:APP_PRICE_PER_KM')]
        private float $pricePerKm,
        #[Autowire(env: 'float:APP_PICKUP_FEE')]
        private float $pickupFee,
        #[Autowire(env: 'float:APP_MINIMUM_FARE')]
        private float $minimumFare,
    ) {
    }

    public function supports(Trip $trip): bool
    {
        return true;
    }

    public function priceFor(Trip $trip): Money
    {
        return Money::euros(max($this->minimumFare, $this->pickupFee + $this->pricePerKm * $trip->distanceKm));
    }
}

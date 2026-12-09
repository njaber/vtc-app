<?php

declare(strict_types=1);

namespace App\Pricing\Policy;

use App\Pricing\Trip;
use App\Shared\Money;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsTaggedItem(priority: 10)]
final readonly class AirportFlatPricing implements PricingPolicy
{
    public function __construct(
        #[Autowire(env: 'float:APP_AIRPORT_FLAT_PRICE')]
        private float $flatPrice,
    ) {
    }

    public function supports(Trip $trip): bool
    {
        return $trip->toAirport;
    }

    public function priceFor(Trip $trip): Money
    {
        return Money::euros($this->flatPrice);
    }
}

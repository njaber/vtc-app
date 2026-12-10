<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Shared\Money;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

#[AsDecorator(PricingResolver::class, priority: 5)]
final readonly class TimeSurchargePricing implements PriceCalculator
{
    public function __construct(
        #[AutowireDecorated]
        private PriceCalculator $inner,
        private TimeSurcharges $surcharges,
    ) {
    }

    public function priceFor(Trip $trip): Money
    {
        $price = $this->inner->priceFor($trip);
        $surcharge = $this->surcharges->forTrip($trip);

        return null === $surcharge ? $price : $price->increasedBy($surcharge->percent);
    }
}

<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Shared\Money;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

#[AsDecorator(PricingResolver::class, priority: 1)]
final readonly class StopFeePricing implements PriceCalculator
{
    public function __construct(
        #[AutowireDecorated]
        private PriceCalculator $inner,
        #[Autowire(env: 'float:APP_STOP_FEE')]
        private float $stopFee,
    ) {
    }

    public function priceFor(Trip $trip): Money
    {
        return $this->inner->priceFor($trip)->add(Money::euros($this->stopFee)->multiply($trip->stops));
    }
}

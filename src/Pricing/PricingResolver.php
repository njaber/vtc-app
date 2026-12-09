<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Pricing\Policy\PricingPolicy;
use App\Shared\Money;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

#[AsAlias(PriceCalculator::class)]
final readonly class PricingResolver implements PriceCalculator
{
    /**
     * @param iterable<PricingPolicy> $policies
     */
    public function __construct(
        #[AutowireIterator('app.pricing_policy')]
        private iterable $policies,
    ) {
    }

    public function priceFor(Trip $trip): Money
    {
        foreach ($this->policies as $policy) {
            if ($policy->supports($trip)) {
                return $policy->priceFor($trip);
            }
        }

        throw new \LogicException('Aucune tarification applicable.');
    }
}

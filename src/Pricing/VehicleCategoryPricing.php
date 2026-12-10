<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Entity\VehicleCategory;
use App\Shared\Money;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

#[AsDecorator(PricingResolver::class, priority: 10)]
final readonly class VehicleCategoryPricing implements PriceCalculator
{
    public function __construct(
        #[AutowireDecorated]
        private PriceCalculator $inner,
        #[Autowire(env: 'int:APP_BUSINESS_SURCHARGE')]
        private int $businessSurcharge,
        #[Autowire(env: 'int:APP_VAN_SURCHARGE')]
        private int $vanSurcharge,
    ) {
    }

    public function priceFor(Trip $trip): Money
    {
        return $this->inner->priceFor($trip)->increasedBy($this->surchargeFor($trip->category));
    }

    private function surchargeFor(VehicleCategory $category): int
    {
        return match ($category) {
            VehicleCategory::Standard => 0,
            VehicleCategory::Business => $this->businessSurcharge,
            VehicleCategory::Van => $this->vanSurcharge,
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Pricing\Policy;

use App\Pricing\Trip;
use App\Shared\Money;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('app.pricing_policy')]
interface PricingPolicy
{
    public function supports(Trip $trip): bool;

    public function priceFor(Trip $trip): Money;
}

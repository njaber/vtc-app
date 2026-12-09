<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Shared\Money;

interface PriceCalculator
{
    public function priceFor(Trip $trip): Money;
}

<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Shared\Money;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

#[AsDecorator(PricingResolver::class)]
final readonly class LoggingPriceCalculator implements PriceCalculator
{
    public function __construct(
        #[AutowireDecorated]
        private PriceCalculator $inner,
        private LoggerInterface $logger,
    ) {
    }

    public function priceFor(Trip $trip): Money
    {
        $price = $this->inner->priceFor($trip);

        $this->logger->info('Prix calculé : {price} pour {km} km en {category} (aéroport : {airport})', [
            'price' => $price->format(),
            'km' => $trip->distanceKm,
            'category' => $trip->category->label(),
            'airport' => $trip->toAirport ? 'oui' : 'non',
        ]);

        return $price;
    }
}

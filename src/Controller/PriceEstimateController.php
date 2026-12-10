<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\VehicleCategory;
use App\Pricing\PriceCalculator;
use App\Pricing\Trip;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

final readonly class PriceEstimateController
{
    public function __construct(
        private PriceCalculator $calculator,
    ) {
    }

    #[Route('/api/estimation', name: 'api_price_estimate', methods: ['GET'])]
    public function __invoke(
        #[MapQueryParameter]
        float $distanceKm,
        #[MapQueryParameter]
        bool $airport = false,
        #[MapQueryParameter]
        VehicleCategory $category = VehicleCategory::Standard,
    ): JsonResponse {
        if ($distanceKm <= 0 || $distanceKm > 1000) {
            return new JsonResponse(['error' => 'La distance doit être comprise entre 0 et 1000 km.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $price = $this->calculator->priceFor(new Trip($distanceKm, $airport, $category));

        return new JsonResponse([
            'distanceKm' => $distanceKm,
            'airport' => $airport,
            'category' => $category->value,
            'priceInCents' => $price->cents,
            'price' => $price->format(),
        ]);
    }
}

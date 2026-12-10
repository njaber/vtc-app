<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\VehicleCategory;
use App\Pricing\PriceCalculator;
use App\Pricing\Trip;
use App\Promotion\PromoCodes;
use App\Shared\Money;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

final readonly class PriceEstimateController
{
    public function __construct(
        private PriceCalculator $calculator,
        private PromoCodes $promoCodes,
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
        #[MapQueryParameter]
        ?string $code = null,
    ): JsonResponse {
        if ($distanceKm <= 0 || $distanceKm > 1000) {
            return new JsonResponse(['error' => 'La distance doit être comprise entre 0 et 1000 km.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        $listPrice = $this->calculator->priceFor(new Trip($distanceKm, $airport, $category));
        $promoCode = $this->promoCodes->findUsable($code);
        $discount = $promoCode?->discountOn($listPrice) ?? Money::zero();
        $price = $listPrice->subtract($discount);

        return new JsonResponse([
            'distanceKm' => $distanceKm,
            'airport' => $airport,
            'category' => $category->value,
            'priceInCents' => $price->cents,
            'price' => $price->format(),
            'listPriceInCents' => $listPrice->cents,
            'listPrice' => $listPrice->format(),
            'discountInCents' => $discount->cents,
            'discount' => $discount->format(),
            'promoCode' => $promoCode?->getCode(),
            'promoError' => null !== $code && '' !== trim($code) && null === $promoCode ? 'Code promo non valable.' : null,
        ]);
    }
}

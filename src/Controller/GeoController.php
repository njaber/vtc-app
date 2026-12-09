<?php

declare(strict_types=1);

namespace App\Controller;

use App\Geo\AddressSearch;
use App\Geo\GeoUnavailable;
use App\Geo\Place;
use App\Geo\RoutePlanner;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final readonly class GeoController
{
    public function __construct(
        private RateLimiterFactoryInterface $geoLimiter,
    ) {
    }

    #[Route('/api/adresses', name: 'api_address_search', methods: ['GET'])]
    public function addresses(Request $request, AddressSearch $search, #[MapQueryParameter] string $q = ''): JsonResponse
    {
        $this->throttle($request);

        try {
            $places = $search->suggest($q);
        } catch (GeoUnavailable) {
            $places = [];
        }

        return $this->cacheable(new JsonResponse(array_map(static fn (Place $place) => [
            'label' => $place->label,
            'airport' => $place->airport,
        ], $places)));
    }

    #[Route('/api/itineraire', name: 'api_itinerary', methods: ['GET'])]
    public function itinerary(
        Request $request,
        RoutePlanner $planner,
        #[MapQueryParameter]
        string $depart,
        #[MapQueryParameter]
        string $arrivee,
    ): JsonResponse {
        $this->throttle($request);

        try {
            $itinerary = $planner->itinerary($depart, $arrivee);
        } catch (GeoUnavailable $e) {
            return new JsonResponse(['error' => $e->getMessage()], JsonResponse::HTTP_SERVICE_UNAVAILABLE);
        }

        if (null === $itinerary) {
            return new JsonResponse(['error' => 'Itinéraire introuvable : vérifiez les adresses ou saisissez la distance.'], JsonResponse::HTTP_NOT_FOUND);
        }

        return $this->cacheable(new JsonResponse([
            'from' => $itinerary->from->label,
            'to' => $itinerary->to->label,
            'distanceKm' => $itinerary->distanceKm,
            'durationMinutes' => $itinerary->durationMinutes,
            'toAirport' => $itinerary->toAirport(),
        ]));
    }

    private function throttle(Request $request): void
    {
        $limit = $this->geoLimiter->create($request->getClientIp())->consume();

        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException($limit->getRetryAfter()->getTimestamp() - time(), 'Trop de requêtes, réessayez dans un instant.');
        }
    }

    private function cacheable(JsonResponse $response): JsonResponse
    {
        return $response->setPrivate()->setMaxAge(3600);
    }
}

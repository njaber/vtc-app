<?php

declare(strict_types=1);

namespace App\Controller;

use App\Geo\AddressSearch;
use App\Geo\GeoUnavailable;
use App\Geo\Place;
use App\Geo\RoutePlanner;
use App\Pricing\Trip;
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

    /**
     * @param array<mixed> $etapes
     */
    #[Route('/api/itineraire', name: 'api_itinerary', methods: ['GET'])]
    public function itinerary(
        Request $request,
        RoutePlanner $planner,
        #[MapQueryParameter]
        string $depart,
        #[MapQueryParameter]
        string $arrivee,
        #[MapQueryParameter]
        array $etapes = [],
    ): JsonResponse {
        $this->throttle($request);

        $via = array_values(array_filter(array_map(static fn (mixed $stop) => \is_string($stop) ? trim($stop) : '', $etapes), static fn (string $stop) => '' !== $stop));
        if (\count($via) > Trip::MAX_STOPS) {
            return new JsonResponse(['error' => \sprintf('%d arrêts intermédiaires au plus.', Trip::MAX_STOPS)], JsonResponse::HTTP_BAD_REQUEST);
        }

        try {
            $itinerary = $planner->itinerary($depart, $arrivee, $via);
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
            'stops' => array_map(static fn (Place $stop) => $stop->label, $itinerary->stops),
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

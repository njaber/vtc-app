<?php

declare(strict_types=1);

namespace App\Geo;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsAlias(AddressSearch::class)]
#[AsAlias(RoutePlanner::class)]
final readonly class Geoplateforme implements AddressSearch, RoutePlanner
{
    private const int CACHE_LIFETIME = 2592000;

    public function __construct(
        private HttpClientInterface $geoplateformeClient,
        private CacheInterface $geoCache,
        private LoggerInterface $logger,
    ) {
    }

    public function suggest(string $query, int $limit = 5): array
    {
        $query = self::normalize($query);
        if (mb_strlen($query) < 3) {
            return [];
        }

        return $this->cached('search', $query.'|'.$limit, fn () => $this->search($query, $limit, autocomplete: true));
    }

    public function itinerary(string $from, string $to, array $via = []): ?Itinerary
    {
        $origin = $this->locate($from);
        $destination = $this->locate($to);
        if (null === $origin || null === $destination) {
            return null;
        }

        $stops = [];
        foreach ($via as $address) {
            $stop = $this->locate($address);
            if (null === $stop) {
                return null;
            }
            $stops[] = $stop;
        }
        $intermediates = array_map(static fn (Place $stop) => $stop->coordinates, $stops);

        $key = implode('|', [$origin->coordinates, ...$intermediates, $destination->coordinates]);
        $route = $this->cached('route', $key, fn () => $this->route($origin->coordinates, $destination->coordinates, $intermediates));
        if (null === $route) {
            return null;
        }

        return new Itinerary($origin, $destination, $route['distanceKm'], $route['durationMinutes'], $stops);
    }

    private function locate(string $address): ?Place
    {
        $address = self::normalize($address);
        if ('' === $address) {
            return null;
        }

        return $this->cached('locate', $address, fn () => $this->search($address, 1, autocomplete: false))[0] ?? null;
    }

    /**
     * @return list<Place>
     */
    private function search(string $query, int $limit, bool $autocomplete): array
    {
        $data = $this->get('/geocodage/search', [
            'q' => $query,
            'limit' => $limit,
            'index' => 'address,poi',
            'autocomplete' => $autocomplete ? 1 : 0,
        ]);

        $places = [];
        foreach (self::list($data['features'] ?? null) as $feature) {
            $place = self::place($feature);
            if (null !== $place) {
                $places[$place->label] = $place;
            }
        }

        return array_values($places);
    }

    /**
     * @param list<Coordinates> $intermediates
     *
     * @return array{distanceKm: float, durationMinutes: int}|null
     */
    private function route(Coordinates $from, Coordinates $to, array $intermediates = []): ?array
    {
        $query = [
            'resource' => 'bdtopo-osrm',
            'profile' => 'car',
            'optimization' => 'fastest',
            'start' => (string) $from,
            'end' => (string) $to,
            'distanceUnit' => 'kilometer',
            'timeUnit' => 'minute',
            'getSteps' => 'false',
        ];
        if ([] !== $intermediates) {
            $query['intermediates'] = implode('|', array_map(strval(...), $intermediates));
        }

        $data = $this->get('/navigation/itineraire', $query);

        $distance = $data['distance'] ?? null;
        $duration = $data['duration'] ?? null;
        if (!is_numeric($distance) || !is_numeric($duration) || $distance <= 0) {
            return null;
        }

        return ['distanceKm' => round((float) $distance, 1), 'durationMinutes' => (int) ceil((float) $duration)];
    }

    /**
     * @param array<string, scalar> $query
     *
     * @return array<mixed>
     */
    private function get(string $path, array $query): array
    {
        try {
            return $this->geoplateformeClient->request('GET', $path, ['query' => $query])->toArray();
        } catch (ExceptionInterface $e) {
            $this->logger->warning('Géoplateforme indisponible : {message}', ['message' => $e->getMessage(), 'path' => $path]);

            throw new GeoUnavailable('Le service de cartographie est indisponible.', previous: $e);
        }
    }

    private static function place(mixed $feature): ?Place
    {
        if (!\is_array($feature) || !\is_array($feature['properties'] ?? null)) {
            return null;
        }

        $geometry = $feature['geometry'] ?? null;
        $coordinates = self::list(\is_array($geometry) ? ($geometry['coordinates'] ?? null) : null);
        if (!isset($coordinates[0], $coordinates[1]) || !is_numeric($coordinates[0]) || !is_numeric($coordinates[1])) {
            return null;
        }

        $properties = $feature['properties'];
        $categories = array_filter(self::list($properties['category'] ?? null), \is_string(...));

        if ('poi' === ($properties['_type'] ?? null)) {
            $name = self::first($properties['name'] ?? null);
            $city = self::first($properties['city'] ?? null);
            $label = null === $city || str_contains((string) $name, $city) ? $name : $name.', '.$city;
        } else {
            $label = \is_string($properties['label'] ?? null) ? $properties['label'] : null;
        }

        if (null === $label || '' === $label) {
            return null;
        }

        return new Place(
            $label,
            new Coordinates((float) $coordinates[0], (float) $coordinates[1]),
            \in_array('aérodrome', $categories, true) || 1 === preg_match('/a[ée]roport/iu', $label),
        );
    }

    /**
     * @return list<mixed>
     */
    private static function list(mixed $value): array
    {
        return \is_array($value) ? array_values($value) : [];
    }

    private static function first(mixed $value): ?string
    {
        $value = \is_array($value) ? ($value[array_key_first($value)] ?? null) : $value;

        return \is_string($value) && '' !== $value ? $value : null;
    }

    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * @template T
     *
     * @param callable(): T $compute
     *
     * @return T
     */
    private function cached(string $kind, string $key, callable $compute): mixed
    {
        return $this->geoCache->get($kind.'.'.hash('xxh128', mb_strtolower($key)), static function (ItemInterface $item) use ($compute) {
            $item->expiresAfter(self::CACHE_LIFETIME);

            return $compute();
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Dispatch;

use App\Booking\RideWorkflow;
use App\Entity\DriverUnavailability;
use App\Entity\Ride;
use App\Entity\RideStatus;

final class DriverRanking
{
    private const int BASE_SCORE = 100;
    private const int PER_RIDE_THAT_DAY = 15;
    private const int PER_RATING_POINT = 10;
    private const float NEUTRAL_RATING = 4.0;
    private const int SAME_AREA_BONUS = 15;

    /**
     * @param iterable<DriverCandidate> $candidates
     *
     * @return list<DriverSuggestion>
     */
    public static function rank(Ride $ride, iterable $candidates): array
    {
        $suggestions = [];
        foreach ($candidates as $candidate) {
            if ($candidate->driver->getVehicle()?->getCategory() !== $ride->getVehicleCategory() || !$candidate->driver->isActive()) {
                continue;
            }
            if ([] !== $candidate->driver->documentIssuesOn($ride->getPickupAt()) || [] !== $candidate->driver->getVehicle()->serviceIssuesOn($ride->getPickupAt())) {
                continue;
            }
            $slotEnd = $ride->getPickupAt()->add(new \DateInterval(RideWorkflow::DRIVER_MARGIN));
            if (array_any($candidate->unavailabilities, static fn (DriverUnavailability $absence) => $absence->overlaps($ride->getPickupAt(), $slotEnd))) {
                continue;
            }

            $others = array_values(array_filter($candidate->ridesThatDay, static fn (Ride $other) => $other !== $ride && RideStatus::Cancelled !== $other->getStatus()));
            if (array_any($others, static fn (Ride $other) => self::conflicts($other, $ride))) {
                continue;
            }

            $score = self::BASE_SCORE - self::PER_RIDE_THAT_DAY * \count($others);
            $reasons = [[] === $others ? 'Aucune autre course ce jour-là' : \sprintf('%d autre%s course%s ce jour-là', \count($others), \count($others) > 1 ? 's' : '', \count($others) > 1 ? 's' : '')];

            if (null !== $candidate->rating) {
                $score += (int) round(self::PER_RATING_POINT * ($candidate->rating - self::NEUTRAL_RATING));
                $reasons[] = \sprintf('Note %s / 5', number_format($candidate->rating, 1, ',', ''));
            }

            $previous = self::previousRide($others, $ride);
            if (null !== $previous && self::area($previous->getDropoffAddress()) === self::area($ride->getPickupAddress())) {
                $score += self::SAME_AREA_BONUS;
                $reasons[] = \sprintf('Déjà à %s après sa course de %s', self::areaLabel($previous->getDropoffAddress()), $previous->getPickupAt()->format('H:i'));
            }

            $suggestions[] = new DriverSuggestion($candidate->driver, $score, $reasons);
        }

        usort($suggestions, static fn (DriverSuggestion $a, DriverSuggestion $b) => [$b->score, $a->driver->getLastName()] <=> [$a->score, $b->driver->getLastName()]);

        return $suggestions;
    }

    public static function area(string $address): string
    {
        return mb_strtolower(self::areaLabel($address));
    }

    private static function areaLabel(string $address): string
    {
        $parts = array_map(trim(...), explode(',', $address));
        $locality = trim((string) preg_replace('/^\d{5}\s*/', '', (string) end($parts)));

        return '' === $locality ? $address : $locality;
    }

    private static function conflicts(Ride $other, Ride $ride): bool
    {
        if (!\in_array($other->getStatus(), [RideStatus::Assigned, RideStatus::InProgress], true)) {
            return false;
        }
        $margin = new \DateInterval(RideWorkflow::DRIVER_MARGIN);

        return $other->getPickupAt() > $ride->getPickupAt()->sub($margin) && $other->getPickupAt() < $ride->getPickupAt()->add($margin);
    }

    /**
     * @param list<Ride> $others
     */
    private static function previousRide(array $others, Ride $ride): ?Ride
    {
        $previous = null;
        foreach ($others as $other) {
            if ($other->getPickupAt() < $ride->getPickupAt() && (null === $previous || $other->getPickupAt() > $previous->getPickupAt())) {
                $previous = $other;
            }
        }

        return $previous;
    }
}

<?php

declare(strict_types=1);

namespace App\Pricing;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class TimeSurcharges
{
    public function __construct(
        #[Autowire(env: 'int:APP_NIGHT_SURCHARGE')]
        private int $night,
        #[Autowire(env: 'int:APP_HOLIDAY_SURCHARGE')]
        private int $holiday,
        #[Autowire(env: 'int:APP_PEAK_SURCHARGE')]
        private int $peak,
    ) {
    }

    public function forTrip(Trip $trip): ?AppliedSurcharge
    {
        return null === $trip->pickupAt || $trip->toAirport ? null : $this->at($trip->pickupAt);
    }

    public function at(\DateTimeImmutable $pickupAt): ?AppliedSurcharge
    {
        $minutes = (int) $pickupAt->format('G') * 60 + (int) $pickupAt->format('i');
        $restDay = '7' === $pickupAt->format('N') || FrenchPublicHolidays::isHoliday($pickupAt);
        $weekday = !$restDay && (int) $pickupAt->format('N') <= 5;

        $candidates = [
            [TimeSurcharge::Night, $this->night, $minutes >= 21 * 60 || $minutes < 6 * 60],
            [TimeSurcharge::Holiday, $this->holiday, $restDay],
            [TimeSurcharge::Peak, $this->peak, $weekday && (self::between($minutes, '07:00', '09:30') || self::between($minutes, '17:00', '19:30'))],
        ];

        $best = null;
        foreach ($candidates as [$kind, $percent, $applies]) {
            if ($applies && $percent > 0 && (null === $best || $percent > $best->percent)) {
                $best = new AppliedSurcharge($kind, $percent);
            }
        }

        return $best;
    }

    private static function between(int $minutes, string $from, string $to): bool
    {
        return $minutes >= self::minutes($from) && $minutes < self::minutes($to);
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map(intval(...), explode(':', $time));

        return $hours * 60 + $minutes;
    }
}

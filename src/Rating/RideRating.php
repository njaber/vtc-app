<?php

declare(strict_types=1);

namespace App\Rating;

final readonly class RideRating
{
    public const int MAX_STARS = 5;

    public function __construct(
        public int $stars,
        public ?string $comment,
        public \DateTimeImmutable $ratedAt,
    ) {
        if ($stars < 1 || $stars > self::MAX_STARS) {
            throw InvalidRating::outOfRange();
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Api\View;

use App\Rating\RideRating;

final readonly class RatingView
{
    private function __construct(
        public int $stars,
        public ?string $comment,
        public \DateTimeImmutable $ratedAt,
    ) {
    }

    public static function of(RideRating $rating): self
    {
        return new self($rating->stars, $rating->comment, $rating->ratedAt);
    }
}

<?php

declare(strict_types=1);

namespace App\Api;

use App\Rating\RideRating;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class RateRideRequest
{
    public function __construct(
        #[Assert\Range(min: 1, max: RideRating::MAX_STARS)]
        public int $stars,
        #[Assert\Length(max: 1000)]
        public ?string $comment = null,
    ) {
    }
}

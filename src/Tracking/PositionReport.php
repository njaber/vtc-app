<?php

declare(strict_types=1);

namespace App\Tracking;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PositionReport
{
    public function __construct(
        #[Assert\Range(min: -90, max: 90)]
        public float $latitude,
        #[Assert\Range(min: -180, max: 180)]
        public float $longitude,
        #[Assert\PositiveOrZero]
        public ?float $accuracy = null,
    ) {
    }
}

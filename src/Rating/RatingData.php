<?php

declare(strict_types=1);

namespace App\Rating;

use Symfony\Component\Validator\Constraints as Assert;

final class RatingData
{
    #[Assert\NotNull(message: 'Choisissez une note.')]
    #[Assert\Range(min: 1, max: RideRating::MAX_STARS)]
    public ?int $stars = null;

    #[Assert\Length(max: 1000)]
    public ?string $comment = null;
}

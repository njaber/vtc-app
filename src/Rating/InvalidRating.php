<?php

declare(strict_types=1);

namespace App\Rating;

final class InvalidRating extends \DomainException
{
    public static function notCompleted(): self
    {
        return new self('Seule une course terminée peut être notée.');
    }

    public static function alreadyRated(): self
    {
        return new self('Cette course a déjà été notée.');
    }

    public static function outOfRange(): self
    {
        return new self(\sprintf('La note doit être comprise entre 1 et %d.', RideRating::MAX_STARS));
    }
}

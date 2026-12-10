<?php

declare(strict_types=1);

namespace App\Promotion;

final class InvalidPromoCode extends \DomainException
{
    public static function unusable(string $code): self
    {
        return new self(\sprintf('Le code promo %s n\'existe pas ou n\'est plus valable.', $code));
    }

    public static function exhausted(string $code): self
    {
        return new self(\sprintf('Le code promo %s a atteint son nombre maximal d\'utilisations.', $code));
    }
}

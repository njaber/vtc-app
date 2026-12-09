<?php

declare(strict_types=1);

namespace App\Security;

final class InvalidAccountLink extends \RuntimeException
{
    public static function create(): self
    {
        return new self('Ce lien est invalide ou a expiré.');
    }
}

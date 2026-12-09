<?php

declare(strict_types=1);

namespace App\Security;

final class AccountAlreadyExists extends \DomainException
{
    public static function forEmail(string $email): self
    {
        return new self(\sprintf('Un compte existe déjà pour %s.', $email));
    }

    public static function customerFile(): self
    {
        return new self('Un dossier client existe déjà pour cette adresse : contactez-nous pour activer votre accès.');
    }
}

<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Validator\Constraints as Assert;

final class Registration
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $firstName = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $lastName = null;

    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\NotBlank]
    #[Assert\Regex('/^\+?[0-9 .()-]{6,30}$/', message: 'Numéro de téléphone invalide.')]
    public ?string $phone = null;

    #[Assert\Length(max: 255)]
    public ?string $company = null;

    #[Assert\NotBlank]
    #[Assert\Length(min: 8, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.')]
    public ?string $plainPassword = null;
}

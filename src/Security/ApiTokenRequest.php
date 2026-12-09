<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Validator\Constraints as Assert;

final class ApiTokenRequest
{
    public const array VALIDITIES = ['30 jours' => 30, '90 jours' => 90, '1 an' => 365, 'Sans expiration' => 0];

    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    public ?string $name = null;

    #[Assert\Choice(choices: self::VALIDITIES)]
    public int $validForDays = 90;
}

<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Validator\Constraints as Assert;

final class PasswordResetRequest
{
    #[Assert\NotBlank]
    #[Assert\Email]
    public ?string $email = null;
}

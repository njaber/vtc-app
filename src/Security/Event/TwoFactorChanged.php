<?php

declare(strict_types=1);

namespace App\Security\Event;

use App\Entity\User;

final readonly class TwoFactorChanged
{
    public function __construct(
        public User $user,
        public bool $enabled,
    ) {
    }
}

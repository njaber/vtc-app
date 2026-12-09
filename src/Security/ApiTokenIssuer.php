<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\ApiToken;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class ApiTokenIssuer
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function issue(User $user, string $name, ?int $validForDays = null): string
    {
        $now = $this->clock->now();
        $plainToken = ApiToken::PREFIX.bin2hex(random_bytes(24));

        $this->entityManager->persist(new ApiToken(
            $user,
            $name,
            $plainToken,
            $now,
            null === $validForDays ? null : $now->modify(\sprintf('+%d days', $validForDays)),
        ));
        $this->entityManager->flush();

        return $plainToken;
    }

    public function revoke(ApiToken $token): void
    {
        $this->entityManager->remove($token);
        $this->entityManager->flush();
    }
}

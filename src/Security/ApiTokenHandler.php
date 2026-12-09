<?php

declare(strict_types=1);

namespace App\Security;

use App\Repository\ApiTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final readonly class ApiTokenHandler implements AccessTokenHandlerInterface
{
    private const int LAST_USED_PRECISION = 300;

    public function __construct(
        private ApiTokenRepository $tokens,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $token = $this->tokens->findOneByPlainToken($accessToken);
        $now = $this->clock->now();

        if (null === $token || !$token->isValidAt($now)) {
            throw new BadCredentialsException('Jeton invalide ou expiré.');
        }

        $lastUsedAt = $token->getLastUsedAt();
        if (null === $lastUsedAt || $now->getTimestamp() - $lastUsedAt->getTimestamp() > self::LAST_USED_PRECISION) {
            $token->markUsed($now);
            $this->entityManager->flush();
        }

        $user = $token->getUser();

        return new UserBadge($user->getUserIdentifier(), static fn () => $user);
    }
}

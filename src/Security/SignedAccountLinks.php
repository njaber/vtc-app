<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Signature\Exception\ExpiredSignatureException;
use Symfony\Component\Security\Core\Signature\Exception\InvalidSignatureException;
use Symfony\Component\Security\Core\Signature\SignatureHasher;

final readonly class SignedAccountLinks
{
    private const int PASSWORD_RESET_LIFETIME = 3600;
    private const int EMAIL_VERIFICATION_LIFETIME = 172800;

    private SignatureHasher $passwordReset;
    private SignatureHasher $emailVerification;

    public function __construct(
        PropertyAccessorInterface $propertyAccessor,
        #[Autowire('%kernel.secret%')]
        string $secret,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {
        $this->passwordReset = new SignatureHasher($propertyAccessor, ['password'], $secret.'|password-reset');
        $this->emailVerification = new SignatureHasher($propertyAccessor, ['email', 'emailVerifiedAt'], $secret.'|email-verification');
    }

    public function passwordResetUrl(User $user): string
    {
        return $this->url('app_reset_password', $this->passwordReset, $user, self::PASSWORD_RESET_LIFETIME);
    }

    public function emailVerificationUrl(User $user): string
    {
        return $this->url('app_verify_email', $this->emailVerification, $user, self::EMAIL_VERIFICATION_LIFETIME);
    }

    public function checkPasswordReset(User $user, int $expires, string $hash): void
    {
        $this->check($this->passwordReset, $user, $expires, $hash);
    }

    public function checkEmailVerification(User $user, int $expires, string $hash): void
    {
        $this->check($this->emailVerification, $user, $expires, $hash);
    }

    private function url(string $route, SignatureHasher $hasher, User $user, int $lifetime): string
    {
        $expires = $this->clock->now()->getTimestamp() + $lifetime;

        return $this->urlGenerator->generate($route, [
            'id' => $user->getId(),
            'expires' => $expires,
            'hash' => $hasher->computeSignatureHash($user, $expires),
        ], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function check(SignatureHasher $hasher, User $user, int $expires, string $hash): void
    {
        try {
            $hasher->verifySignatureHash($user, $expires, $hash);
        } catch (InvalidSignatureException|ExpiredSignatureException) {
            throw InvalidAccountLink::create();
        }
    }
}

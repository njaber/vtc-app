<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\User;
use App\Security\Event\TwoFactorChanged;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final readonly class TwoFactorSetup
{
    private const string SESSION_KEY = 'two_factor_pending_secret';

    public function __construct(
        private TotpAuthenticatorInterface $totp,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $dispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function pendingSecret(SessionInterface $session): string
    {
        $secret = $session->get(self::SESSION_KEY);
        if (!\is_string($secret)) {
            $secret = $this->totp->generateSecret();
            $session->set(self::SESSION_KEY, $secret);
        }

        return $secret;
    }

    public function qrCode(User $user, string $secret): string
    {
        $content = $this->totp->getQRContent(new PendingTotp($user->getEmail(), $secret));
        $svg = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd()))->writeString($content);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * @return list<string>
     */
    public function enable(User $user, SessionInterface $session, string $code): array
    {
        $secret = $this->pendingSecret($session);
        if (!$this->totp->checkCode(new PendingTotp($user->getEmail(), $secret), self::clean($code))) {
            throw new InvalidTwoFactorCode();
        }

        $backupCodes = BackupCodes::generate();
        $user->enableTwoFactor($secret, BackupCodes::hashAll($backupCodes), $this->clock->now());
        $this->entityManager->flush();
        $session->remove(self::SESSION_KEY);
        $this->dispatcher->dispatch(new TwoFactorChanged($user, true));

        return $backupCodes;
    }

    public function disable(User $user, string $code): void
    {
        $this->ensureValid($user, $code);

        $user->disableTwoFactor();
        $this->entityManager->flush();
        $this->dispatcher->dispatch(new TwoFactorChanged($user, false));
    }

    /**
     * @return list<string>
     */
    public function regenerateBackupCodes(User $user, string $code): array
    {
        $this->ensureValid($user, $code);

        $backupCodes = BackupCodes::generate();
        $user->replaceBackupCodes(BackupCodes::hashAll($backupCodes));
        $this->entityManager->flush();

        return $backupCodes;
    }

    private function ensureValid(User $user, string $code): void
    {
        if (!$user->isTotpAuthenticationEnabled() || !$this->totp->checkCode($user, self::clean($code))) {
            throw new InvalidTwoFactorCode();
        }
    }

    private static function clean(string $code): string
    {
        return (string) preg_replace('/\D/', '', $code);
    }
}

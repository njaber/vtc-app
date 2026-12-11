<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AuditLog;
use App\Entity\User;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class TwoFactorTest extends AppWebTestCase
{
    public function testEnablingTwoFactorThenLoggingInAsksForACode(): void
    {
        $secret = $this->enableTwoFactor();

        $this->client->request('GET', '/securite');
        self::assertSelectorTextContains('.card', 'Activée');

        $this->client->restart();
        $this->submitPassword();
        self::assertSelectorTextContains('h1', 'Vérification en deux étapes');

        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/connexion/verification');
        $this->client->followRedirect();

        $this->client->submitForm('Valider', ['_auth_code' => '000000' === self::code($secret) ? '111111' : '000000']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Code invalide');

        $this->client->submitForm('Valider', ['_auth_code' => self::code($secret)]);
        self::assertResponseRedirects('http://localhost/admin');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Tableau de bord');

        $actions = array_map(static fn (AuditLog $log): string => $log->getAction(), $this->entityManager()->getRepository(AuditLog::class)->findBy([], ['id' => 'ASC']));
        self::assertSame(['security.2fa_enabled', 'security.login', 'security.2fa_failed', 'security.2fa_passed'], $actions);
    }

    public function testBackupCodeWorksOnlyOnce(): void
    {
        $this->enableTwoFactor();
        $backupCode = $this->client->getCrawler()->filter('.backup-codes code')->first()->text();

        $this->client->restart();
        $this->submitPassword();
        $this->client->submitForm('Valider', ['_auth_code' => $backupCode]);
        self::assertResponseRedirects('/connexion/suite');

        $this->client->restart();
        $this->submitPassword();
        $this->client->submitForm('Valider', ['_auth_code' => $backupCode]);
        $this->client->followRedirect();
        self::assertSelectorExists('.flash--error');
        self::assertSame(7, $this->findOne(User::class)->countBackupCodes());
    }

    public function testWrongCodeDoesNotEnableAndDisablingNeedsACode(): void
    {
        $this->logIn($this->createUser());
        $this->client->request('GET', '/securite');
        $this->client->submitForm('Activer', ['code' => '12345']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Code invalide');
        self::assertFalse($this->findOne(User::class)->isTotpAuthenticationEnabled());

        $this->client->restart();
        $secret = $this->enableTwoFactor();
        $this->client->request('GET', '/securite');
        $this->client->submitForm('Désactiver', ['code' => 'abcdef']);
        self::assertTrue($this->findOne(User::class)->isTotpAuthenticationEnabled());

        $this->client->request('GET', '/securite');
        $this->client->submitForm('Désactiver', ['code' => self::code($secret)]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'désactivée');
        self::assertFalse($this->findOne(User::class)->isTotpAuthenticationEnabled());
    }

    public function testSettingsNeedAFullLogin(): void
    {
        $this->client->request('GET', '/securite');

        self::assertResponseRedirects('/connexion');
    }

    private function enableTwoFactor(): string
    {
        $user = $this->entityManager()->getRepository(User::class)->findOneBy([]) ?? $this->createUser();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/securite');
        self::assertSelectorExists('.qr img[src^="data:image/svg+xml;base64,"]');
        $secret = $crawler->filter('.steps code')->text();

        $this->client->submitForm('Activer', ['code' => self::code($secret)]);
        self::assertResponseRedirects('/securite', 303);
        $this->client->followRedirect();
        self::assertSelectorCount(8, '.backup-codes li');

        return $secret;
    }

    private function createUser(): User
    {
        $user = new User('admin@test.local');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'secret123'));
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        return $user;
    }

    private function submitPassword(): void
    {
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'admin@test.local', '_password' => 'secret123']);
        self::assertResponseRedirects('/connexion/suite');
        $this->client->followRedirect();
        self::assertResponseRedirects('/connexion/verification');
        $this->client->followRedirect();
    }

    private static function code(string $secret): string
    {
        self::assertNotSame('', $secret);

        return TOTP::createFromSecret($secret, new NativeClock())->now();
    }
}

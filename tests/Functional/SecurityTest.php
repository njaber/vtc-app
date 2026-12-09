<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SecurityTest extends AppWebTestCase
{
    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/admin/courses');

        self::assertResponseRedirects('/connexion');
    }

    public function testLoginWithValidCredentials(): void
    {
        $user = new User('admin@test.local');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'secret123'));
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'admin@test.local', '_password' => 'secret123']);

        self::assertResponseRedirects('/connexion/suite');
        $this->client->followRedirect();
        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Tableau de bord');
    }

    public function testLoginWithWrongPassword(): void
    {
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'nobody@test.local', '_password' => 'nope']);
        $this->client->followRedirect();

        self::assertSelectorExists('.flash--error');
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class PasswordResetTest extends AppWebTestCase
{
    public function testResetPasswordWithEmailedLink(): void
    {
        $this->createUser('claire@example.com', 'ancienmotdepasse');

        $this->client->request('GET', '/connexion');
        $this->client->clickLink('Mot de passe oublié ?');
        $this->client->submitForm('Envoyer le lien', ['forgot_password[email]' => 'Claire@Example.com']);

        self::assertResponseRedirects('/connexion');
        self::assertEmailCount(1);
        $link = $this->linkFrom(self::getMailerMessage());

        $this->client->request('GET', $link);
        $this->client->submitForm('Enregistrer', [
            'new_password[plainPassword][first]' => 'nouveaumotdepasse',
            'new_password[plainPassword][second]' => 'nouveaumotdepasse',
        ]);
        self::assertResponseRedirects('/connexion');

        $this->client->followRedirect();
        $this->client->submitForm('Se connecter', ['_username' => 'claire@example.com', '_password' => 'nouveaumotdepasse']);
        self::assertResponseRedirects('/connexion/suite');

        $this->client->request('GET', '/deconnexion');
        $this->client->request('GET', $link);
        self::assertResponseRedirects('/mot-de-passe-oublie');
    }

    public function testUnknownEmailGivesTheSameAnswer(): void
    {
        $this->client->request('GET', '/mot-de-passe-oublie');
        $this->client->submitForm('Envoyer le lien', ['forgot_password[email]' => 'personne@example.com']);

        self::assertResponseRedirects('/connexion');
        self::assertEmailCount(0);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Si un compte correspond');
    }

    public function testTamperedLinkIsRejected(): void
    {
        $user = $this->createUser('claire@example.com', 'ancienmotdepasse');

        $this->client->request('GET', '/mot-de-passe/nouveau?id='.$user->getId().'&expires='.(time() + 600).'&hash=forged');

        self::assertResponseRedirects('/mot-de-passe-oublie');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'invalide ou a expiré');
    }

    private function createUser(string $email, string $password): User
    {
        $user = new User($email);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        return $user;
    }

    private function linkFrom(\Symfony\Component\Mime\RawMessage $email): string
    {
        \assert($email instanceof Email);
        preg_match('#href="(http[^"]+)"#', (string) $email->getHtmlBody(), $matches);

        return html_entity_decode($matches[1]);
    }
}

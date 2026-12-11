<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\AuditLog;
use App\Entity\Customer;
use App\Entity\Ride;
use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuditAndSmsTest extends AppWebTestCase
{
    public function testRideLifecycleIsJournaledAndShownToAdmins(): void
    {
        $ride = $this->bookRide($this->createCustomer());
        $this->workflow()->assign($ride, $this->createDriver());
        $this->workflow()->start($ride);
        $this->workflow()->complete($ride);

        $this->logIn();
        $this->client->request('GET', '/admin/journal');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.table', 'Course C-000001 réservée pour Claire Martin');
        self::assertSelectorTextContains('.table', 'Course C-000001 affectée à Nicolas Robert');
        self::assertSelectorTextContains('.table', 'Facture F-');
        self::assertSelectorTextContains('.table', 'Système');

        $this->client->request('GET', '/admin/journal?categorie=billing');
        self::assertSelectorCount(1, '.table tbody tr');

        $this->client->request('GET', '/admin/journal?q=affect');
        self::assertSelectorCount(1, '.table tbody tr');

        $this->client->request('GET', '/admin/courses/'.$ride->getId());
        self::assertSelectorCount(4, '#historique tbody tr');
    }

    public function testLoginsAreJournaled(): void
    {
        $user = new User('admin@test.local');
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'secret123'));
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();

        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'Admin@Test.local', '_password' => 'mauvais']);
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => 'admin@test.local', '_password' => 'secret123']);

        $logs = $this->entityManager()->getRepository(AuditLog::class)->findBy([], ['id' => 'ASC']);
        self::assertCount(2, $logs);
        self::assertSame('security.login_failed', $logs[0]->getAction());
        self::assertSame('admin@test.local', $logs[0]->getActor());
        self::assertSame('127.0.0.1', $logs[0]->getIp());
        self::assertSame('security.login', $logs[1]->getAction());
        self::assertSame(['method' => 'password'], $logs[1]->getContext());
    }

    public function testJournalIsForAdminsOnly(): void
    {
        $this->logIn(User::forCustomer($this->createCustomer()));
        $this->client->request('GET', '/admin/journal');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAssignmentTextsDriverAndConsentingCustomer(): void
    {
        $customer = $this->createCustomer();
        $ride = $this->bookRide($customer);
        $this->workflow()->assign($ride, $this->createDriver());

        self::assertNotificationCount(1);
        self::assertStringStartsWith('Nouvelle course C-000001', self::smsTexts()[0]);

        $customer = $this->findOne(Customer::class);
        $customer->setSmsNotifications(true);
        $this->entityManager()->flush();
        $this->workflow()->cancel($this->findOne(Ride::class));

        self::assertNotificationCount(3);
        $texts = self::smsTexts();
        self::assertStringStartsWith('VTC Manager : votre course C-000001', $texts[1]);
        self::assertStringStartsWith('Course C-000001 du', $texts[2]);
    }

    /**
     * @return list<string>
     */
    private static function smsTexts(): array
    {
        return array_values(array_unique(array_map(static fn ($message): string => $message->getSubject(), self::getNotifierMessages())));
    }

    public function testCustomerFormHasSmsConsent(): void
    {
        $this->logIn();
        $customer = $this->createCustomer();

        $this->client->request('GET', '/admin/clients/'.$customer->getId().'/modifier');
        $this->client->submitForm('Enregistrer', ['customer[smsNotifications]' => true]);

        self::assertTrue($this->findOne(Customer::class)->acceptsSms());
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Customer;
use App\Entity\Ride;
use App\Entity\User;
use App\Rating\RatingRequests;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\NativeClock;

final class RatingTest extends AppWebTestCase
{
    protected function tearDown(): void
    {
        Clock::set(new NativeClock());
        parent::tearDown();
    }

    public function testCustomerRatesACompletedRideOnce(): void
    {
        $ride = $this->completedRide();
        $this->logIn(User::forCustomer($ride->getCustomer()));

        $this->client->request('GET', '/mon-compte/courses/'.$ride->getId());
        $this->client->submitForm('Envoyer mon avis', ['rating[stars]' => '4', 'rating[comment]' => 'Très ponctuel.']);
        self::assertResponseRedirects('/mon-compte/courses/'.$ride->getId(), 303);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--success', 'Merci');
        self::assertSelectorTextContains('#note', 'Très ponctuel.');
        self::assertSelectorNotExists('form[name=rating]');

        $this->logIn();
        $this->client->request('GET', '/admin/chauffeurs/'.$ride->getDriver()?->getId());
        self::assertSelectorTextContains('.details', '4,0 / 5');
        self::assertSelectorTextContains('.reviews', 'Très ponctuel.');
    }

    public function testRideInProgressCannotBeRated(): void
    {
        $ride = $this->bookRide($this->createCustomer());
        $this->workflow()->assign($ride, $this->createDriver());
        $this->workflow()->start($ride);
        $this->logIn(User::forCustomer($ride->getCustomer()));

        $this->client->request('GET', '/mon-compte/courses/'.$ride->getId());
        self::assertSelectorNotExists('form[name=rating]');

        $this->client->request('POST', '/mon-compte/courses/'.$ride->getId().'/note', ['rating' => ['stars' => '5']]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'ne peut pas');
        self::assertNull($this->findOne(Ride::class)->getRating());
    }

    public function testRatingRequestIsSentTheDayAfterToCustomersWithAnAccount(): void
    {
        Clock::set(new MockClock('-30 hours'));
        $withAccount = $this->completedRide();
        $this->persistUser(User::forCustomer($withAccount->getCustomer()));
        $withoutAccount = $this->completedRide($this->createCustomer('sans.compte@example.com'), 'XY-999-ZZ');
        Clock::set(new NativeClock());
        Clock::set(new MockClock('-5 hours'));
        $recent = $this->completedRide($withAccount->getCustomer(), 'GD-404-GH');
        Clock::set(new NativeClock());
        $before = \count(self::getMailerMessages());

        $requests = static::getContainer()->get(RatingRequests::class);
        self::assertSame(1, $requests->sendDue());
        self::assertSame(0, $requests->sendDue());

        self::assertEmailCount($before + 1);
        $email = self::sentEmail($before);
        self::assertStringStartsWith('Comment s\'est passée', (string) $email->getSubject());
        self::assertStringContainsString('/mon-compte/courses/'.$withAccount->getId().'#note', self::linkIn($email));
        self::assertNull($this->findOne(Ride::class, ['id' => $withoutAccount->getId()])->getRatingRequestedAt());
        self::assertNull($this->findOne(Ride::class, ['id' => $recent->getId()])->getRatingRequestedAt());
    }

    private function completedRide(?Customer $customer = null, string $plate = 'AB-123-CD'): Ride
    {
        $ride = $this->bookRide($customer ?? $this->createCustomer(), '+1 hour');
        $this->workflow()->assign($ride, $this->createDriver($plate));
        $this->workflow()->start($ride);
        $this->workflow()->complete($ride);

        return $ride;
    }

    private function persistUser(User $user): void
    {
        $user->setPassword('unused');
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();
    }
}

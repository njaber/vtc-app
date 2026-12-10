<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Ride;
use App\Entity\User;
use App\Tracking\DriverPositions;
use Symfony\Component\Mercure\Update;

final class DriverTrackingTest extends AppWebTestCase
{
    public function testDriverSharesPositionAndCustomerAndAdminSeeIt(): void
    {
        $ride = $this->startedRide();
        $this->client->disableReboot();
        $driverUser = $this->logIn(User::forDriver($ride->getDriver() ?? self::fail()));

        $this->client->request('GET', '/chauffeur/courses/'.$ride->getId());
        self::assertSelectorExists('[data-controller="position-share"]');

        $this->postPosition($ride, ['latitude' => 48.8443, 'longitude' => 2.3744, 'accuracy' => 12.4]);
        self::assertResponseStatusCodeSame(204);

        $updates = $this->publishedUpdates();
        self::assertSame(['rides', 'customers/'.$ride->getCustomer()->getId().'/rides'], array_map(static fn (Update $u) => $u->getTopics()[0], $updates));
        self::assertTrue($updates[0]->isPrivate());
        self::assertStringContainsString('<turbo-stream action="replace" target="ride-'.$ride->getId().'-position">', $updates[0]->getData());
        self::assertStringContainsString('data-latitude="48.8443"', $updates[0]->getData());

        $ride = $this->findOne(Ride::class, ['id' => $ride->getId()]);
        $this->logIn(User::forCustomer($ride->getCustomer()));
        $this->client->request('GET', '/mon-compte/courses/'.$ride->getId());
        self::assertSelectorExists('#ride-'.$ride->getId().'-map[data-turbo-permanent]');
        self::assertSelectorTextContains('#ride-'.$ride->getId().'-position', 'précision 12 m');

        $this->logIn();
        $this->client->request('GET', '/admin/courses/'.$ride->getId());
        self::assertSelectorExists('#ride-'.$ride->getId().'-position[data-longitude="2.3744"]');

        $this->workflow()->complete($this->findOne(Ride::class, ['id' => $ride->getId()]));
        self::assertNull(static::getContainer()->get(DriverPositions::class)->latest($this->findOne(Ride::class, ['id' => $ride->getId()])));
        $this->client->request('GET', '/admin/courses/'.$ride->getId());
        self::assertSelectorNotExists('.ride-map');

        $this->client->loginUser($this->findOne(User::class, ['email' => $driverUser->getEmail()]));
        $this->postPosition($ride, ['latitude' => 48.85, 'longitude' => 2.37]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testOnlyTheAssignedDriverMayReportAValidPosition(): void
    {
        $ride = $this->startedRide();
        $this->client->disableReboot();

        $this->logIn(User::forDriver($this->createDriver('ZZ-999-ZZ')));
        $this->postPosition($ride, ['latitude' => 48.85, 'longitude' => 2.37]);
        self::assertResponseStatusCodeSame(403);

        $this->logIn(User::forDriver($this->findOne(Ride::class, ['id' => $ride->getId()])->getDriver() ?? self::fail()));
        $this->postPosition($ride, ['latitude' => 123, 'longitude' => 2.37]);
        self::assertResponseStatusCodeSame(422);

        $this->postPosition($ride, ['latitude' => 48.85, 'longitude' => 2.37], token: 'faux');
        self::assertResponseStatusCodeSame(403);
    }

    public function testNothingIsSharedBeforeTheRideStarts(): void
    {
        $ride = $this->bookRide($this->createCustomer(), '+1 hour');
        $this->workflow()->assign($ride, $this->createDriver());
        $this->client->disableReboot();
        $this->logIn(User::forDriver($ride->getDriver() ?? self::fail()));

        $this->client->request('GET', '/chauffeur/courses/'.$ride->getId());
        self::assertSelectorNotExists('[data-controller="position-share"]');

        $this->postPosition($ride, ['latitude' => 48.85, 'longitude' => 2.37]);
        self::assertResponseStatusCodeSame(409);
    }

    /**
     * @param array<string, float> $coordinates
     */
    private function postPosition(Ride $ride, array $coordinates, string $token = 'csrf-token'): void
    {
        $this->client->request('POST', '/chauffeur/courses/'.$ride->getId().'/position', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token,
            'HTTP_ORIGIN' => 'http://localhost',
        ], content: json_encode($coordinates, \JSON_THROW_ON_ERROR));
    }

    private function startedRide(): Ride
    {
        $ride = $this->bookRide($this->createCustomer(), '+1 hour');
        $this->workflow()->assign($ride, $this->createDriver());
        $this->workflow()->start($ride);

        return $ride;
    }

    /**
     * @return list<Update>
     */
    private function publishedUpdates(): array
    {
        $updates = [];
        foreach (static::getContainer()->get('mercure.hub.default.traceable')->getMessages() as $message) {
            if (\is_array($message) && $message['object'] instanceof Update) {
                $updates[] = $message['object'];
            }
        }

        return $updates;
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Realtime\RideUpdatePublisher;
use Symfony\Component\Mercure\Update;

final class RealtimeTest extends AppWebTestCase
{
    public function testRideChangeRefreshesEveryConcernedAudience(): void
    {
        $ride = $this->bookRide($this->createCustomer(), '+1 day');
        $driver = $this->createDriver();
        $this->client->disableReboot();
        $this->logIn();

        $this->client->request('GET', '/admin/courses/'.$ride->getId());
        $this->client->submitForm('Affecter', ['assign_driver[driver]' => (string) $driver->getId()]);
        self::assertResponseRedirects();

        $updates = $this->publishedUpdates();
        self::assertSame(
            ['rides', 'customers/'.$ride->getCustomer()->getId().'/rides', 'drivers/'.$driver->getId().'/rides'],
            array_map(static fn (Update $u) => $u->getTopics()[0], $updates),
        );
        foreach ($updates as $update) {
            self::assertTrue($update->isPrivate());
            self::assertSame(RideUpdatePublisher::REFRESH, $update->getData());
        }
    }

    public function testCustomerPagesSubscribeOnlyToTheirOwnTopic(): void
    {
        $ride = $this->bookRide($customer = $this->createCustomer(), '+1 day');
        $this->logIn(User::forCustomer($customer));

        foreach (['/mon-compte', '/mon-compte/courses/'.$ride->getId()] as $page) {
            $crawler = $this->client->request('GET', $page);

            self::assertSame(
                'http://localhost/.well-known/mercure?match=customers%2F'.$customer->getId().'%2Frides',
                $crawler->filter('turbo-mercure-stream-source')->attr('src'),
            );
        }
    }

    /**
     * @return list<Update>
     */
    private function publishedUpdates(): array
    {
        $hub = static::getContainer()->get('mercure.hub.default.traceable');
        $updates = [];
        foreach ($hub->getMessages() as $message) {
            if (\is_array($message) && $message['object'] instanceof Update) {
                $updates[] = $message['object'];
            }
        }

        return $updates;
    }
}

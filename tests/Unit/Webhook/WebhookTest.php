<?php

declare(strict_types=1);

namespace App\Tests\Unit\Webhook;

use App\Entity\User;
use App\Entity\WebhookDelivery;
use App\Entity\WebhookEndpoint;
use App\Entity\WebhookEventType;
use App\Webhook\WebhookSignature;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    public function testSignatureFollowsStandardWebhooks(): void
    {
        $key = random_bytes(24);
        $secret = 'whsec_'.base64_encode($key);
        $expected = 'v1,'.base64_encode(hash_hmac('sha256', 'evt_1.1700000000.{"a":1}', $key, true));

        self::assertSame($expected, WebhookSignature::sign($secret, 'evt_1', 1700000000, '{"a":1}'));
        self::assertNotSame($expected, WebhookSignature::sign($secret, 'evt_1', 1700000001, '{"a":1}'));
        self::assertMatchesRegularExpression('#^whsec_[A-Za-z0-9+/]{32}$#', WebhookSignature::generateSecret());
    }

    public function testRejectsPlainHttpAndEmptySubscriptions(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new WebhookEndpoint(new User('a@test.local'), 'http://exemple.fr/hook', null, [WebhookEventType::RideBooked], WebhookSignature::generateSecret(), new \DateTimeImmutable());
    }

    public function testSubscriptionsAndPing(): void
    {
        $endpoint = self::endpoint();

        self::assertTrue($endpoint->subscribesTo(WebhookEventType::RideBooked));
        self::assertFalse($endpoint->subscribesTo(WebhookEventType::InvoiceIssued));
        self::assertTrue($endpoint->subscribesTo(WebhookEventType::Ping));
        self::assertNotContains(WebhookEventType::Ping, WebhookEventType::subscribable());
    }

    public function testDeliveryIsRetriedWithBackoffThenGivesUp(): void
    {
        $delivery = new WebhookDelivery(self::endpoint(), 'evt_1', WebhookEventType::RideBooked, '{}', new \DateTimeImmutable());
        $now = new \DateTimeImmutable();

        self::assertSame(60, $delivery->recordFailure(500, 'Réponse HTTP 500', $now));
        self::assertSame(300, $delivery->recordFailure(500, 'Réponse HTTP 500', $now));
        self::assertSame(1800, $delivery->recordFailure(null, 'Timeout', $now));
        self::assertSame(7200, $delivery->recordFailure(null, 'Timeout', $now));
        self::assertTrue($delivery->isPending());
        self::assertNull($delivery->recordFailure(503, 'Réponse HTTP 503', $now));
        self::assertFalse($delivery->isPending());
        self::assertSame('Échec', $delivery->getStatusLabel());

        $delivery->retry();
        self::assertTrue($delivery->isPending());
        $delivery->recordSuccess(204, $now);
        self::assertSame('Livré', $delivery->getStatusLabel());
    }

    public function testEndpointIsDisabledAfterConsecutiveFailures(): void
    {
        $endpoint = self::endpoint();
        $now = new \DateTimeImmutable();

        for ($i = 1; $i < WebhookEndpoint::MAX_CONSECUTIVE_FAILURES; ++$i) {
            self::assertFalse($endpoint->recordFailure($now));
        }
        $endpoint->recordSuccess($now);
        self::assertSame(0, $endpoint->getConsecutiveFailures());

        for ($i = 1; $i < WebhookEndpoint::MAX_CONSECUTIVE_FAILURES; ++$i) {
            $endpoint->recordFailure($now);
        }
        self::assertTrue($endpoint->recordFailure($now));
        self::assertFalse($endpoint->isActive());

        $endpoint->enable();
        self::assertTrue($endpoint->isActive());
    }

    private static function endpoint(): WebhookEndpoint
    {
        return new WebhookEndpoint(new User('a@test.local'), 'https://exemple.fr/hook', null, [WebhookEventType::RideBooked, WebhookEventType::RideCancelled], WebhookSignature::generateSecret(), new \DateTimeImmutable());
    }
}

<?php

declare(strict_types=1);

namespace App\Webhook;

use App\Entity\Customer;
use App\Entity\WebhookDelivery;
use App\Entity\WebhookEndpoint;
use App\Entity\WebhookEventType;
use App\Repository\WebhookEndpointRepository;
use App\Webhook\Message\DeliverWebhook;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Serializer\SerializerInterface;

final readonly class WebhookPublisher
{
    public function __construct(
        private WebhookEndpointRepository $endpoints,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
        private SerializerInterface $serializer,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function publish(WebhookEventType $type, array $data, ?Customer $customer): int
    {
        $endpoints = array_filter(
            $this->endpoints->findActive(),
            static fn (WebhookEndpoint $endpoint): bool => $endpoint->subscribesTo($type) && self::canSee($endpoint, $customer),
        );

        return \count($this->deliver($endpoints, $type, $data));
    }

    public function ping(WebhookEndpoint $endpoint): WebhookDelivery
    {
        return $this->deliver([$endpoint], WebhookEventType::Ping, ['message' => 'Test de votre webhook VTC Manager.'])[0];
    }

    public function redeliver(WebhookDelivery $delivery): void
    {
        $delivery->retry();
        $this->entityManager->flush();
        $this->bus->dispatch(new DeliverWebhook((int) $delivery->getId()));
    }

    private static function canSee(WebhookEndpoint $endpoint, ?Customer $customer): bool
    {
        $owner = $endpoint->getOwner();

        return \in_array('ROLE_ADMIN', $owner->getRoles(), true)
            || (null !== $customer && null !== $owner->getCustomer() && $owner->getCustomer()->getId() === $customer->getId());
    }

    /**
     * @param iterable<WebhookEndpoint> $endpoints
     * @param array<string, mixed>      $data
     *
     * @return list<WebhookDelivery>
     */
    private function deliver(iterable $endpoints, WebhookEventType $type, array $data): array
    {
        $now = $this->clock->now();
        $deliveries = [];
        foreach ($endpoints as $endpoint) {
            $eventId = 'evt_'.bin2hex(random_bytes(12));
            $payload = $this->serializer->serialize([
                'id' => $eventId,
                'type' => $type->value,
                'createdAt' => $now,
                'data' => $data,
            ], 'json');

            $delivery = new WebhookDelivery($endpoint, $eventId, $type, $payload, $now);
            $this->entityManager->persist($delivery);
            $deliveries[] = $delivery;
        }

        if ([] === $deliveries) {
            return [];
        }

        $this->entityManager->flush();
        foreach ($deliveries as $delivery) {
            $this->bus->dispatch(new DeliverWebhook((int) $delivery->getId()));
        }

        return $deliveries;
    }
}

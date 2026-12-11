<?php

declare(strict_types=1);

namespace App\Webhook;

use App\Audit\AuditSubject;
use App\Audit\AuditTrail;
use App\Repository\WebhookDeliveryRepository;
use App\Webhook\Message\DeliverWebhook;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsMessageHandler]
final readonly class DeliverWebhookHandler
{
    public function __construct(
        private WebhookDeliveryRepository $deliveries,
        #[Autowire(service: 'webhook.client')]
        private HttpClientInterface $client,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
        private AuditTrail $audit,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DeliverWebhook $message): void
    {
        $delivery = $this->deliveries->find($message->deliveryId);
        if (null === $delivery || !$delivery->isPending()) {
            return;
        }
        $endpoint = $delivery->getEndpoint();
        if (!$endpoint->isActive()) {
            return;
        }

        $timestamp = $this->clock->now()->getTimestamp();
        $statusCode = null;
        $error = null;
        try {
            $statusCode = $this->client->request('POST', $endpoint->getUrl(), [
                'body' => $delivery->getPayload(),
                'headers' => [
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'VTC-Manager-Webhooks/1.0',
                    'Webhook-Id' => $delivery->getEventId(),
                    'Webhook-Timestamp' => (string) $timestamp,
                    'Webhook-Signature' => WebhookSignature::sign($endpoint->getSecret(), $delivery->getEventId(), $timestamp, $delivery->getPayload()),
                ],
            ])->getStatusCode();
            if ($statusCode < 200 || $statusCode >= 300) {
                $error = \sprintf('Réponse HTTP %d', $statusCode);
            }
        } catch (TransportExceptionInterface|TransportException $e) {
            $error = $e->getMessage();
        }

        $now = $this->clock->now();
        if (null === $error) {
            $delivery->recordSuccess($statusCode, $now);
            $endpoint->recordSuccess($now);
            $this->entityManager->flush();

            return;
        }

        $retryIn = $delivery->recordFailure($statusCode, $error, $now);
        $disabled = null === $retryIn && $endpoint->recordFailure($now);
        $this->entityManager->flush();
        $this->logger->warning('Webhook {event} vers {url} en échec (essai {attempt}) : {error}', [
            'event' => $delivery->getEventId(),
            'url' => $endpoint->getUrl(),
            'attempt' => $delivery->getAttempts(),
            'error' => $error,
        ]);

        if (null !== $retryIn) {
            $this->bus->dispatch(new DeliverWebhook($message->deliveryId), [new DelayStamp($retryIn * 1000)]);
        }
        if ($disabled) {
            $this->audit->record(
                'webhook.disabled',
                \sprintf('Webhook %s désactivé après %d livraisons en échec', $endpoint->getUrl(), $endpoint->getConsecutiveFailures()),
                AuditSubject::of('webhook', $endpoint->getId()),
            );
        }
    }
}

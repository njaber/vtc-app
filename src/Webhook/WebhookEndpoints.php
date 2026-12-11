<?php

declare(strict_types=1);

namespace App\Webhook;

use App\Audit\AuditSubject;
use App\Audit\AuditTrail;
use App\Entity\User;
use App\Entity\WebhookEndpoint;
use App\Repository\WebhookEndpointRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class WebhookEndpoints
{
    public const int MAX_PER_OWNER = 5;

    public function __construct(
        private WebhookEndpointRepository $endpoints,
        private EntityManagerInterface $entityManager,
        private AuditTrail $audit,
        private ClockInterface $clock,
    ) {
    }

    public function create(User $owner, WebhookEndpointData $data): WebhookEndpoint
    {
        if ($this->endpoints->countForOwner($owner) >= self::MAX_PER_OWNER) {
            throw new \DomainException(\sprintf('%d webhooks au plus par compte.', self::MAX_PER_OWNER));
        }

        $endpoint = new WebhookEndpoint(
            $owner,
            (string) $data->url,
            '' === trim((string) $data->description) ? null : trim((string) $data->description),
            $data->events,
            WebhookSignature::generateSecret(),
            $this->clock->now(),
        );
        $this->entityManager->persist($endpoint);
        $this->entityManager->flush();
        $this->audit->record('webhook.created', \sprintf('Webhook créé vers %s', $endpoint->getUrl()), AuditSubject::of('webhook', $endpoint->getId()));

        return $endpoint;
    }

    public function enable(WebhookEndpoint $endpoint): void
    {
        $endpoint->enable();
        $this->entityManager->flush();
        $this->audit->record('webhook.enabled', \sprintf('Webhook %s réactivé', $endpoint->getUrl()), AuditSubject::of('webhook', $endpoint->getId()));
    }

    public function remove(WebhookEndpoint $endpoint): void
    {
        $this->audit->record('webhook.deleted', \sprintf('Webhook vers %s supprimé', $endpoint->getUrl()), AuditSubject::of('webhook', $endpoint->getId()));
        $this->entityManager->remove($endpoint);
        $this->entityManager->flush();
    }
}

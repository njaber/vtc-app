<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WebhookDeliveryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: WebhookDeliveryRepository::class)]
#[ORM\Index(name: 'webhook_delivery_created_at_idx', columns: ['created_at'])]
class WebhookDelivery
{
    public const int MAX_ATTEMPTS = 5;
    public const array RETRY_DELAYS = [60, 300, 1800, 7200];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private WebhookEndpoint $endpoint;

    #[ORM\Column(length: 40)]
    private string $eventId;

    #[ORM\Column(length: 40, enumType: WebhookEventType::class)]
    private WebhookEventType $eventType;

    #[ORM\Column(type: Types::TEXT)]
    private string $payload;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(options: ['default' => 0])]
    private int $attempts = 0;

    #[ORM\Column(nullable: true)]
    private ?int $lastStatusCode = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lastError = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastAttemptAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deliveredAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $failedAt = null;

    public function __construct(WebhookEndpoint $endpoint, string $eventId, WebhookEventType $eventType, string $payload, \DateTimeImmutable $createdAt)
    {
        $this->endpoint = $endpoint;
        $this->eventId = $eventId;
        $this->eventType = $eventType;
        $this->payload = $payload;
        $this->createdAt = $createdAt;
    }

    public function isPending(): bool
    {
        return null === $this->deliveredAt && null === $this->failedAt;
    }

    public function recordSuccess(int $statusCode, \DateTimeImmutable $at): void
    {
        ++$this->attempts;
        $this->lastStatusCode = $statusCode;
        $this->lastError = null;
        $this->lastAttemptAt = $at;
        $this->deliveredAt = $at;
    }

    public function recordFailure(?int $statusCode, string $error, \DateTimeImmutable $at): ?int
    {
        ++$this->attempts;
        $this->lastStatusCode = $statusCode;
        $this->lastError = mb_substr($error, 0, 255);
        $this->lastAttemptAt = $at;

        if ($this->attempts >= self::MAX_ATTEMPTS) {
            $this->failedAt = $at;

            return null;
        }

        return self::RETRY_DELAYS[min($this->attempts, \count(self::RETRY_DELAYS)) - 1];
    }

    public function retry(): void
    {
        $this->attempts = 0;
        $this->failedAt = null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEndpoint(): WebhookEndpoint
    {
        return $this->endpoint;
    }

    public function getEventId(): string
    {
        return $this->eventId;
    }

    public function getEventType(): WebhookEventType
    {
        return $this->eventType;
    }

    public function getPayload(): string
    {
        return $this->payload;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getLastStatusCode(): ?int
    {
        return $this->lastStatusCode;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getLastAttemptAt(): ?\DateTimeImmutable
    {
        return $this->lastAttemptAt;
    }

    public function getDeliveredAt(): ?\DateTimeImmutable
    {
        return $this->deliveredAt;
    }

    public function getFailedAt(): ?\DateTimeImmutable
    {
        return $this->failedAt;
    }

    public function getStatusLabel(): string
    {
        return match (true) {
            null !== $this->deliveredAt => 'Livré',
            null !== $this->failedAt => 'Échec',
            0 === $this->attempts => 'En attente',
            default => 'Nouvel essai prévu',
        };
    }
}

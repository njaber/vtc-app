<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WebhookEndpointRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: WebhookEndpointRepository::class)]
class WebhookEndpoint
{
    public const int MAX_CONSECUTIVE_FAILURES = 10;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    #[ORM\Column(length: 255)]
    private string $url;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $description;

    #[ORM\Column(length: 64)]
    private string $secret;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $events;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $disabledAt = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $consecutiveFailures = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastSuccessAt = null;

    /**
     * @param list<WebhookEventType> $events
     */
    public function __construct(User $owner, string $url, ?string $description, array $events, string $secret, \DateTimeImmutable $createdAt)
    {
        if (!str_starts_with($url, 'https://')) {
            throw new \InvalidArgumentException('L\'adresse d\'un webhook doit être en HTTPS.');
        }
        if ([] === $events) {
            throw new \InvalidArgumentException('Un webhook doit s\'abonner à au moins un événement.');
        }

        $this->owner = $owner;
        $this->url = $url;
        $this->description = $description;
        $this->events = array_values(array_unique(array_map(static fn (WebhookEventType $type): string => $type->value, $events)));
        $this->secret = $secret;
        $this->createdAt = $createdAt;
    }

    public function subscribesTo(WebhookEventType $type): bool
    {
        return WebhookEventType::Ping === $type || \in_array($type->value, $this->events, true);
    }

    public function recordSuccess(\DateTimeImmutable $at): void
    {
        $this->consecutiveFailures = 0;
        $this->lastSuccessAt = $at;
    }

    public function recordFailure(\DateTimeImmutable $at): bool
    {
        ++$this->consecutiveFailures;
        if (null === $this->disabledAt && $this->consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
            $this->disabledAt = $at;

            return true;
        }

        return false;
    }

    public function enable(): void
    {
        $this->disabledAt = null;
        $this->consecutiveFailures = 0;
    }

    public function isActive(): bool
    {
        return null === $this->disabledAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getSecret(): string
    {
        return $this->secret;
    }

    /**
     * @return list<WebhookEventType>
     */
    public function getEvents(): array
    {
        return array_values(array_filter(array_map(WebhookEventType::tryFrom(...), $this->events)));
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDisabledAt(): ?\DateTimeImmutable
    {
        return $this->disabledAt;
    }

    public function getConsecutiveFailures(): int
    {
        return $this->consecutiveFailures;
    }

    public function getLastSuccessAt(): ?\DateTimeImmutable
    {
        return $this->lastSuccessAt;
    }
}

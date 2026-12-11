<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AuditLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AuditLogRepository::class, readOnly: true)]
#[ORM\Index(name: 'audit_log_occurred_at_idx', columns: ['occurred_at'])]
#[ORM\Index(name: 'audit_log_subject_idx', columns: ['subject_type', 'subject_id'])]
class AuditLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @param array<string, scalar|null> $context
     */
    public function __construct(
        #[ORM\Column]
        private \DateTimeImmutable $occurredAt,
        #[ORM\Column(length: 60)]
        private string $action,
        #[ORM\Column(length: 255)]
        private string $summary,
        #[ORM\Column(length: 180, nullable: true)]
        private ?string $actor = null,
        #[ORM\Column(length: 40, nullable: true)]
        private ?string $subjectType = null,
        #[ORM\Column(nullable: true)]
        private ?int $subjectId = null,
        #[ORM\Column(length: 45, nullable: true)]
        private ?string $ip = null,
        #[ORM\Column(type: Types::JSON, options: ['default' => '{}'])]
        private array $context = [],
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getCategory(): AuditCategory
    {
        return AuditCategory::ofAction($this->action);
    }

    public function getSummary(): string
    {
        return $this->summary;
    }

    public function getActor(): ?string
    {
        return $this->actor;
    }

    public function getSubjectType(): ?string
    {
        return $this->subjectType;
    }

    public function getSubjectId(): ?int
    {
        return $this->subjectId;
    }

    public function getIp(): ?string
    {
        return $this->ip;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function getContext(): array
    {
        return $this->context;
    }
}

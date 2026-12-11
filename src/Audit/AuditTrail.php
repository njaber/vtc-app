<?php

declare(strict_types=1);

namespace App\Audit;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

final readonly class AuditTrail
{
    public const string RETENTION = '-1 year';

    public function __construct(
        private Connection $connection,
        private Security $security,
        private RequestStack $requestStack,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, scalar|null> $context
     */
    public function record(string $action, string $summary, ?AuditSubject $subject = null, array $context = [], ?string $actor = null): void
    {
        $user = $this->security->getUser();

        $this->connection->insert('audit_log', [
            'occurred_at' => $this->clock->now(),
            'action' => $action,
            'summary' => mb_substr($summary, 0, 255),
            'actor' => $actor ?? ($user instanceof User ? $user->getEmail() : null),
            'subject_type' => $subject?->type,
            'subject_id' => $subject?->id,
            'ip' => $this->requestStack->getMainRequest()?->getClientIp(),
            'context' => $context,
        ], [
            'occurred_at' => Types::DATETIME_IMMUTABLE,
            'context' => Types::JSON,
        ]);
    }
}

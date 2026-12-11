<?php

declare(strict_types=1);

namespace App\Audit;

final readonly class AuditSubject
{
    private function __construct(
        public string $type,
        public ?int $id,
    ) {
    }

    public static function of(string $type, ?int $id): self
    {
        return new self($type, $id);
    }
}

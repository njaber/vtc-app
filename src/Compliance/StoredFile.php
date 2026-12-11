<?php

declare(strict_types=1);

namespace App\Compliance;

final readonly class StoredFile
{
    public function __construct(
        public string $name,
        public string $originalName,
        public string $mimeType,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Compliance\Event;

use App\Entity\DriverDocument;

final readonly class DriverDocumentExpiring
{
    public function __construct(
        public DriverDocument $document,
    ) {
    }
}

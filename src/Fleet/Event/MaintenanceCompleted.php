<?php

declare(strict_types=1);

namespace App\Fleet\Event;

use App\Entity\MaintenanceItem;

final readonly class MaintenanceCompleted
{
    public function __construct(
        public MaintenanceItem $item,
    ) {
    }
}

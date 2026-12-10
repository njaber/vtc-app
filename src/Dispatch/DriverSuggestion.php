<?php

declare(strict_types=1);

namespace App\Dispatch;

use App\Entity\Driver;

final readonly class DriverSuggestion
{
    /**
     * @param list<string> $reasons
     */
    public function __construct(
        public Driver $driver,
        public int $score,
        public array $reasons,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Api\View;

final readonly class RidePage
{
    /**
     * @param list<RideView> $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Geo;

interface AddressSearch
{
    /**
     * @return list<Place>
     */
    public function suggest(string $query, int $limit = 5): array;
}

<?php

declare(strict_types=1);

namespace App\Entity;

enum VehicleCategory: string
{
    case Standard = 'standard';
    case Business = 'business';
    case Van = 'van';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'Berline',
            self::Business => 'Berline affaires',
            self::Van => 'Van',
        };
    }

    public function seats(): int
    {
        return match ($this) {
            self::Standard, self::Business => 4,
            self::Van => 7,
        };
    }

    public static function maxSeats(): int
    {
        return max(array_map(static fn (self $category) => $category->seats(), self::cases()));
    }
}

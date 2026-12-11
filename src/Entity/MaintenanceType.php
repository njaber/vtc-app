<?php

declare(strict_types=1);

namespace App\Entity;

enum MaintenanceType: string
{
    case Service = 'service';
    case OilChange = 'oil_change';
    case Tyres = 'tyres';
    case TechnicalInspection = 'technical_inspection';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Service => 'Révision',
            self::OilChange => 'Vidange',
            self::Tyres => 'Pneumatiques',
            self::TechnicalInspection => 'Contrôle technique',
            self::Other => 'Autre intervention',
        };
    }

    public function blocksWhenOverdue(): bool
    {
        return self::TechnicalInspection === $this;
    }

    /**
     * @return array{months: ?int, km: ?int}|null
     */
    public function interval(): ?array
    {
        return match ($this) {
            self::Service => ['months' => 12, 'km' => 20_000],
            self::OilChange => ['months' => 12, 'km' => 15_000],
            self::Tyres => ['months' => null, 'km' => 40_000],
            self::TechnicalInspection => ['months' => 12, 'km' => null],
            self::Other => null,
        };
    }
}

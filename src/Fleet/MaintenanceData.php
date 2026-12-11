<?php

declare(strict_types=1);

namespace App\Fleet;

use App\Entity\MaintenanceType;
use Symfony\Component\Validator\Constraints as Assert;

#[Assert\Expression('this.dueOn !== null or this.dueKm !== null', message: 'Indiquez une échéance : une date, un kilométrage, ou les deux.')]
final class MaintenanceData
{
    #[Assert\NotNull(message: 'Choisissez l\'intervention.')]
    public ?MaintenanceType $type = null;

    public ?\DateTimeImmutable $dueOn = null;

    #[Assert\PositiveOrZero]
    public ?int $dueKm = null;

    #[Assert\Length(max: 255)]
    public ?string $notes = null;
}

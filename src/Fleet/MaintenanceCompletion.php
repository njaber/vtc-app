<?php

declare(strict_types=1);

namespace App\Fleet;

use Symfony\Component\Validator\Constraints as Assert;

final class MaintenanceCompletion
{
    #[Assert\NotNull(message: 'Indiquez la date de l\'intervention.')]
    public ?\DateTimeImmutable $doneOn = null;

    #[Assert\PositiveOrZero]
    public ?int $doneKm = null;

    #[Assert\PositiveOrZero]
    public ?int $costCents = null;
}

<?php

declare(strict_types=1);

namespace App\Billing;

use Symfony\Component\Validator\Constraints as Assert;

final class CreditNoteData
{
    #[Assert\NotBlank(message: 'Indiquez le motif de l\'annulation.')]
    #[Assert\Length(max: 500)]
    public ?string $reason = null;
}

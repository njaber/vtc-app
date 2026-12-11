<?php

declare(strict_types=1);

namespace App\Billing;

use App\Entity\RideExpense;
use App\Entity\RideExpenseType;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

final class RideExpenseData
{
    #[Assert\NotNull(message: 'Choisissez le type de frais.')]
    public ?RideExpenseType $type = null;

    #[Assert\NotNull(message: 'Indiquez le montant.')]
    #[Assert\Range(min: 1, max: RideExpense::MAX_AMOUNT_CENTS, notInRangeMessage: 'Le montant doit être compris entre 0,01 € et 500 €.')]
    public ?int $amountCents = null;

    #[Assert\Length(max: 255)]
    public ?string $description = null;

    #[Assert\NotNull(message: 'Joignez le justificatif.')]
    #[Assert\File(
        maxSize: '5M',
        mimeTypes: ['application/pdf', 'image/jpeg', 'image/png'],
        mimeTypesMessage: 'Envoyez un PDF, un JPEG ou un PNG.',
    )]
    public ?UploadedFile $receipt = null;
}

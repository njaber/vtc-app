<?php

declare(strict_types=1);

namespace App\Compliance;

use App\Entity\DriverDocumentType;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

final class DriverDocumentData
{
    #[Assert\NotNull(message: 'Choisissez le type de document.')]
    public ?DriverDocumentType $type = null;

    #[Assert\NotNull(message: 'Indiquez la date de fin de validité.')]
    public ?\DateTimeImmutable $expiresOn = null;

    #[Assert\File(
        maxSize: '5M',
        mimeTypes: ['application/pdf', 'image/jpeg', 'image/png'],
        mimeTypesMessage: 'Envoyez un PDF, un JPEG ou un PNG.',
    )]
    public ?UploadedFile $file = null;
}

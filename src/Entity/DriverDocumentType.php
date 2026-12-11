<?php

declare(strict_types=1);

namespace App\Entity;

enum DriverDocumentType: string
{
    case DrivingLicence = 'driving_licence';
    case VtcCard = 'vtc_card';
    case MedicalCertificate = 'medical_certificate';
    case Insurance = 'insurance';

    public function label(): string
    {
        return match ($this) {
            self::DrivingLicence => 'Permis de conduire',
            self::VtcCard => 'Carte professionnelle VTC',
            self::MedicalCertificate => 'Visite médicale',
            self::Insurance => 'Assurance transport de personnes',
        };
    }
}

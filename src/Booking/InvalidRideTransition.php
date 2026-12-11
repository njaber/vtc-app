<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\DriverDocumentType;
use App\Entity\RideStatus;
use App\Entity\VehicleCategory;

final class InvalidRideTransition extends \DomainException
{
    public static function from(RideStatus $status, string $action): self
    {
        return new self(\sprintf('Impossible de %s une course au statut « %s ».', $action, $status->label()));
    }

    public static function inactiveDriver(): self
    {
        return new self('Ce chauffeur est inactif.');
    }

    public static function driverWithoutVehicle(): self
    {
        return new self('Ce chauffeur n\'a pas de véhicule.');
    }

    public static function vehicleMismatch(VehicleCategory $expected): self
    {
        return new self(\sprintf('Cette course demande un véhicule de gamme « %s ».', $expected->label()));
    }

    /**
     * @param non-empty-list<DriverDocumentType> $types
     */
    public static function invalidDocuments(array $types): self
    {
        return new self(\sprintf(
            'Documents manquants ou expirés à la date de la course : %s.',
            implode(', ', array_map(static fn (DriverDocumentType $type) => mb_lcfirst($type->label()), $types)),
        ));
    }

    /**
     * @param non-empty-list<string> $issues
     */
    public static function vehicleUnavailable(array $issues): self
    {
        return new self(\sprintf('Véhicule indisponible à la date de la course : %s.', implode(', ', $issues)));
    }

    public static function tooEarlyForNoShow(\DateTimeImmutable $from): self
    {
        return new self(\sprintf('L\'absence du client ne peut être déclarée qu\'à partir de %s.', $from->format('H:i')));
    }

    public static function driverAbsent(): self
    {
        return new self('Ce chauffeur est indisponible à l\'horaire de la course.');
    }

    public static function driverUnavailable(): self
    {
        return new self('Ce chauffeur a déjà une course à un horaire proche.');
    }
}

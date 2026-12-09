<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\RideStatus;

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

    public static function driverUnavailable(): self
    {
        return new self('Ce chauffeur a déjà une course à un horaire proche.');
    }
}

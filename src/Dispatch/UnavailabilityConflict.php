<?php

declare(strict_types=1);

namespace App\Dispatch;

use App\Entity\Ride;

final class UnavailabilityConflict extends \DomainException
{
    /**
     * @param non-empty-list<Ride> $rides
     */
    public static function withRides(array $rides): self
    {
        return new self(\sprintf(
            'Courses déjà affectées pendant cette période : %s. Réaffectez-les d\'abord.',
            implode(', ', array_map(static fn (Ride $ride) => \sprintf('%s (%s)', $ride->getReference(), $ride->getPickupAt()->format('d/m H:i')), $rides)),
        ));
    }

    public static function overlapping(): self
    {
        return new self('Cette période chevauche une indisponibilité déjà déclarée.');
    }

    public static function inThePast(): self
    {
        return new self('Cette période est déjà passée.');
    }
}

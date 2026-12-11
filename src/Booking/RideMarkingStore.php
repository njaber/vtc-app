<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\Driver;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Pricing\WaitingTime;
use App\Shared\Money;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;

final readonly class RideMarkingStore implements MarkingStoreInterface
{
    public const string AT = 'at';
    public const string DRIVER = 'driver';
    public const string WAITING = 'waiting';
    public const string FEE = 'fee';

    public function getMarking(object $subject): Marking
    {
        return new Marking([self::ride($subject)->getStatus()->value => 1]);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function setMarking(object $subject, Marking $marking, array $context = []): void
    {
        $ride = self::ride($subject);
        $status = RideStatus::from((string) array_key_first($marking->getPlaces()));

        match ($status) {
            RideStatus::Assigned => $ride->assign(self::driver($context)),
            RideStatus::InProgress => $ride->start(self::at($context)),
            RideStatus::Completed => $ride->complete(self::at($context), self::waiting($context)),
            RideStatus::Cancelled => $ride->cancel(self::at($context), self::fee($context)),
            RideStatus::NoShow => $ride->markNoShow(self::at($context), self::fee($context) ?? Money::zero()),
            RideStatus::Booked => throw new \LogicException('Une course ne revient jamais à l\'état « réservée ».'),
        };
    }

    private static function ride(object $subject): Ride
    {
        return $subject instanceof Ride ? $subject : throw new \InvalidArgumentException(\sprintf('Sujet inattendu : %s.', get_debug_type($subject)));
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function at(array $context): \DateTimeImmutable
    {
        $at = $context[self::AT] ?? null;

        return $at instanceof \DateTimeImmutable ? $at : throw new \InvalidArgumentException('Date de transition manquante.');
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function waiting(array $context): ?WaitingTime
    {
        $waiting = $context[self::WAITING] ?? null;

        return null === $waiting || $waiting instanceof WaitingTime ? $waiting : throw new \InvalidArgumentException('Temps d\'attente invalide.');
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function fee(array $context): ?Money
    {
        $fee = $context[self::FEE] ?? null;

        return null === $fee || $fee instanceof Money ? $fee : throw new \InvalidArgumentException('Frais invalides.');
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function driver(array $context): Driver
    {
        $driver = $context[self::DRIVER] ?? null;

        return $driver instanceof Driver ? $driver : throw new \InvalidArgumentException('Chauffeur manquant.');
    }
}

<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Event\RideReminderDue;
use App\Repository\RideRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final readonly class RideReminders
{
    public const string AHEAD = '+24 hours';
    public const string MINIMUM_NOTICE = '-12 hours';

    public function __construct(
        private RideRepository $rides,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function sendDue(): int
    {
        $now = $this->clock->now();
        $due = array_filter(
            $this->rides->findNeedingReminder($now, $now->modify(self::AHEAD), $now->modify(self::MINIMUM_NOTICE)),
            static fn ($ride) => $ride->needsReminder($now),
        );

        foreach ($due as $ride) {
            $ride->markReminderSent($now);
        }
        $this->entityManager->flush();

        foreach ($due as $ride) {
            $this->eventDispatcher->dispatch(new RideReminderDue($ride));
        }

        return \count($due);
    }
}

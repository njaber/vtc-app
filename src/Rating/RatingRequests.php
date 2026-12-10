<?php

declare(strict_types=1);

namespace App\Rating;

use App\Entity\Ride;
use App\Rating\Event\RatingRequestDue;
use App\Repository\RideRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final readonly class RatingRequests
{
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
            $this->rides->findAwaitingRatingRequest($now->modify(Ride::RATING_REQUEST_DELAY), $now->modify(Ride::RATING_REQUEST_LIMIT)),
            static fn (Ride $ride) => $ride->needsRatingRequest($now),
        );

        foreach ($due as $ride) {
            $ride->markRatingRequested($now);
        }
        $this->entityManager->flush();

        foreach ($due as $ride) {
            $this->eventDispatcher->dispatch(new RatingRequestDue($ride));
        }

        return \count($due);
    }
}

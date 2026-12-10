<?php

declare(strict_types=1);

namespace App\Rating;

use App\Entity\Ride;
use App\Rating\Event\RideRated;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final readonly class RideRater
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function rate(Ride $ride, int $stars, ?string $comment): void
    {
        $ride->rate(new RideRating($stars, $comment, $this->clock->now()));
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new RideRated($ride));
    }
}

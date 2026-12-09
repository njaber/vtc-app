<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Event\RideAssigned;
use App\Booking\Event\RideCancelled;
use App\Booking\Event\RideCompleted;
use App\Booking\Event\RideStarted;
use App\Entity\Driver;
use App\Entity\Ride;
use App\Repository\RideRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final readonly class RideWorkflow
{
    private const string DRIVER_MARGIN = 'PT90M';

    public function __construct(
        private RideRepository $rides,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function assign(Ride $ride, Driver $driver): void
    {
        if ($this->rides->driverHasConflict($driver, $ride, new \DateInterval(self::DRIVER_MARGIN))) {
            throw InvalidRideTransition::driverUnavailable();
        }

        $ride->assign($driver);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new RideAssigned($ride));
    }

    public function start(Ride $ride): void
    {
        $ride->start($this->clock->now());
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new RideStarted($ride));
    }

    public function complete(Ride $ride): void
    {
        $this->entityManager->wrapInTransaction(function () use ($ride): void {
            $ride->complete($this->clock->now());
            $this->eventDispatcher->dispatch(new RideCompleted($ride));
        });
    }

    public function cancel(Ride $ride): void
    {
        $ride->cancel($this->clock->now());
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new RideCancelled($ride));
    }
}

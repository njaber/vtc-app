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
use Symfony\Component\Workflow\WorkflowInterface;

final readonly class RideWorkflow
{
    private const string DRIVER_MARGIN = 'PT90M';

    public function __construct(
        private WorkflowInterface $rideStateMachine,
        private RideRepository $rides,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function can(Ride $ride, RideTransition $transition): bool
    {
        return $this->rideStateMachine->can($ride, $transition->value);
    }

    public function assign(Ride $ride, Driver $driver): void
    {
        $this->ensureCan($ride, RideTransition::Assign);
        if ($this->rides->driverHasConflict($driver, $ride, new \DateInterval(self::DRIVER_MARGIN))) {
            throw InvalidRideTransition::driverUnavailable();
        }

        $this->apply($ride, RideTransition::Assign, [RideMarkingStore::DRIVER => $driver]);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new RideAssigned($ride));
    }

    public function start(Ride $ride): void
    {
        $this->ensureCan($ride, RideTransition::Start);
        $this->apply($ride, RideTransition::Start);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new RideStarted($ride));
    }

    public function complete(Ride $ride): void
    {
        $this->ensureCan($ride, RideTransition::Complete);
        $this->entityManager->wrapInTransaction(function () use ($ride): void {
            $this->apply($ride, RideTransition::Complete);
            $this->eventDispatcher->dispatch(new RideCompleted($ride));
        });
    }

    public function cancel(Ride $ride): void
    {
        $this->ensureCan($ride, RideTransition::Cancel);
        $this->apply($ride, RideTransition::Cancel);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new RideCancelled($ride));
    }

    private function ensureCan(Ride $ride, RideTransition $transition): void
    {
        if (!$this->can($ride, $transition)) {
            throw InvalidRideTransition::from($ride->getStatus(), $transition->verb());
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function apply(Ride $ride, RideTransition $transition, array $context = []): void
    {
        $this->rideStateMachine->apply($ride, $transition->value, $context + [RideMarkingStore::AT => $this->clock->now()]);
    }
}

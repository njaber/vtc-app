<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Event\RideAssigned;
use App\Booking\Event\RideCancelled;
use App\Booking\Event\RideCompleted;
use App\Booking\Event\RideStarted;
use App\Entity\Driver;
use App\Entity\Ride;
use App\Pricing\WaitingCharges;
use App\Repository\DriverUnavailabilityRepository;
use App\Repository\RideRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Workflow\WorkflowInterface;

final readonly class RideWorkflow
{
    public const string DRIVER_MARGIN = 'PT90M';

    public function __construct(
        private WorkflowInterface $rideStateMachine,
        private RideRepository $rides,
        private DriverUnavailabilityRepository $unavailabilities,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
        private WaitingCharges $waitingCharges,
    ) {
    }

    public function can(Ride $ride, RideTransition $transition): bool
    {
        return $this->rideStateMachine->can($ride, $transition->value);
    }

    public function assign(Ride $ride, Driver $driver): void
    {
        $this->ensureCan($ride, RideTransition::Assign);
        $margin = new \DateInterval(self::DRIVER_MARGIN);
        if ($this->rides->driverHasConflict($driver, $ride, $margin)) {
            throw InvalidRideTransition::driverUnavailable();
        }
        if ($this->unavailabilities->hasOverlap($driver, $ride->getPickupAt(), $ride->getPickupAt()->add($margin))) {
            throw InvalidRideTransition::driverAbsent();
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

    public function complete(Ride $ride, int $waitingMinutes = 0): void
    {
        $this->ensureCan($ride, RideTransition::Complete);
        try {
            $waiting = $this->waitingCharges->for($waitingMinutes);
        } catch (\InvalidArgumentException $e) {
            throw new InvalidRideTransition($e->getMessage(), previous: $e);
        }

        $this->entityManager->wrapInTransaction(function () use ($ride, $waiting): void {
            $this->apply($ride, RideTransition::Complete, [RideMarkingStore::WAITING => $waiting]);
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

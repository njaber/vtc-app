<?php

declare(strict_types=1);

namespace App\Fleet;

use App\Entity\MaintenanceItem;
use App\Entity\Ride;
use App\Entity\Vehicle;
use App\Fleet\Event\MaintenanceCompleted;
use App\Fleet\Event\MaintenanceDue;
use App\Fleet\Event\VehicleServiceChanged;
use App\Repository\MaintenanceItemRepository;
use App\Repository\RideRepository;
use App\Shared\Money;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final readonly class VehicleMaintenance
{
    public function __construct(
        private MaintenanceItemRepository $items,
        private RideRepository $rides,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function schedule(Vehicle $vehicle, MaintenanceData $data): MaintenanceItem
    {
        if (null === $data->type) {
            throw new \InvalidArgumentException('Intervention incomplète.');
        }

        $item = $vehicle->scheduleMaintenance($data->type, $data->dueOn, $data->dueKm, $data->notes);
        $this->entityManager->persist($item);
        $this->entityManager->flush();

        return $item;
    }

    public function complete(MaintenanceItem $item, MaintenanceCompletion $completion): ?MaintenanceItem
    {
        if (null === $completion->doneOn) {
            throw new \InvalidArgumentException('Date d\'intervention manquante.');
        }
        if ($completion->doneOn > $this->clock->now()) {
            throw new \DomainException('Une intervention ne peut pas être datée dans le futur.');
        }

        $vehicle = $item->getVehicle();
        $item->complete($completion->doneOn, $completion->doneKm, null === $completion->costCents ? null : Money::fromCents($completion->costCents));
        if (null !== $completion->doneKm && $completion->doneKm > (int) $vehicle->getMileageKm()) {
            $vehicle->recordMileage($completion->doneKm);
        }

        $next = $item->next();
        if (null !== $next) {
            $vehicle->getMaintenanceItems()->add($next);
            $this->entityManager->persist($next);
        }

        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new MaintenanceCompleted($item));

        return $next;
    }

    public function recordMileage(Vehicle $vehicle, int $km): void
    {
        $vehicle->recordMileage($km);
        $this->entityManager->flush();
    }

    /**
     * @return list<Ride>
     */
    public function putOutOfService(Vehicle $vehicle, string $reason): array
    {
        $vehicle->putOutOfService($reason, $this->clock->now());
        $this->entityManager->flush();

        $toReassign = $this->ridesToReassign($vehicle);
        $this->eventDispatcher->dispatch(new VehicleServiceChanged($vehicle, \count($toReassign)));

        return $toReassign;
    }

    public function returnToService(Vehicle $vehicle): void
    {
        $vehicle->returnToService();
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new VehicleServiceChanged($vehicle));
    }

    /**
     * @return list<Ride>
     */
    public function ridesToReassign(Vehicle $vehicle): array
    {
        return $this->rides->findUpcomingAssignedToVehicle($vehicle, $this->clock->now());
    }

    public function sendDueAlerts(): int
    {
        $now = $this->clock->now();
        $sent = 0;

        foreach ($this->items->findPendingWithoutAlert() as $item) {
            if (!$item->needsAlert($now)) {
                continue;
            }

            $item->markAlertSent($now);
            $this->entityManager->flush();
            $this->eventDispatcher->dispatch(new MaintenanceDue($item));
            ++$sent;
        }

        return $sent;
    }
}

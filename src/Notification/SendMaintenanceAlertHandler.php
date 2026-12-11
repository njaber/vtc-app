<?php

declare(strict_types=1);

namespace App\Notification;

use App\Notification\Message\SendMaintenanceAlert;
use App\Repository\DriverRepository;
use App\Repository\MaintenanceItemRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendMaintenanceAlertHandler
{
    public function __construct(
        private MaintenanceItemRepository $items,
        private DriverRepository $drivers,
        private Mailer $mailer,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SendMaintenanceAlert $message): void
    {
        $item = $this->items->find($message->itemId);

        if (null !== $item) {
            $this->mailer->sendMaintenanceAlert($item, $this->drivers->findOneBy(['vehicle' => $item->getVehicle()]), $this->clock->now());
        }
    }
}

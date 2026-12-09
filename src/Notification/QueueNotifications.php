<?php

declare(strict_types=1);

namespace App\Notification;

use App\Billing\Event\InvoiceIssued;
use App\Booking\Event\RideAssigned;
use App\Booking\Event\RideBooked;
use App\Booking\Event\RideCancelled;
use App\Entity\Ride;
use App\Notification\Message\RideNotificationType;
use App\Notification\Message\SendInvoice;
use App\Notification\Message\SendRideNotification;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class QueueNotifications
{
    public function __construct(
        private MessageBusInterface $bus,
    ) {
    }

    #[AsEventListener]
    public function onRideBooked(RideBooked $event): void
    {
        $this->queue($event->ride, RideNotificationType::Booked);
    }

    #[AsEventListener]
    public function onRideAssigned(RideAssigned $event): void
    {
        $this->queue($event->ride, RideNotificationType::Assigned);
    }

    #[AsEventListener]
    public function onRideCancelled(RideCancelled $event): void
    {
        $this->queue($event->ride, RideNotificationType::Cancelled);
    }

    #[AsEventListener]
    public function onInvoiceIssued(InvoiceIssued $event): void
    {
        $this->bus->dispatch(new SendInvoice((int) $event->invoice->getId()));
    }

    private function queue(Ride $ride, RideNotificationType $type): void
    {
        $this->bus->dispatch(new SendRideNotification((int) $ride->getId(), $type));
    }
}

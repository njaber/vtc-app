<?php

declare(strict_types=1);

namespace App\Notification;

use App\Billing\Event\CreditNoteIssued;
use App\Billing\Event\InvoiceIssued;
use App\Billing\Event\InvoiceReminderDue;
use App\Booking\Event\RideAssigned;
use App\Booking\Event\RideBooked;
use App\Booking\Event\RideCancelled;
use App\Booking\Event\RideReminderDue;
use App\Entity\Ride;
use App\Notification\Message\AccountEmailType;
use App\Notification\Message\RideNotificationType;
use App\Notification\Message\SendAccountEmail;
use App\Notification\Message\SendCreditNote;
use App\Notification\Message\SendDriverStatement;
use App\Notification\Message\SendInvoice;
use App\Notification\Message\SendRideNotification;
use App\Payroll\Event\DriverStatementIssued;
use App\Rating\Event\RatingRequestDue;
use App\Security\Event\CustomerRegistered;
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
        if (null !== $event->ride->getSeries()) {
            return;
        }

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

    #[AsEventListener]
    public function onDriverStatementIssued(DriverStatementIssued $event): void
    {
        $this->bus->dispatch(new SendDriverStatement((int) $event->statement->getId()));
    }

    #[AsEventListener]
    public function onCreditNoteIssued(CreditNoteIssued $event): void
    {
        $this->bus->dispatch(new SendCreditNote((int) $event->creditNote->getId()));
    }

    #[AsEventListener]
    public function onRideReminderDue(RideReminderDue $event): void
    {
        $this->queue($event->ride, RideNotificationType::Reminder);
    }

    #[AsEventListener]
    public function onRatingRequestDue(RatingRequestDue $event): void
    {
        $this->queue($event->ride, RideNotificationType::RatingRequest);
    }

    #[AsEventListener]
    public function onInvoiceReminderDue(InvoiceReminderDue $event): void
    {
        $this->bus->dispatch(new SendInvoice((int) $event->invoice->getId(), reminder: true));
    }

    #[AsEventListener]
    public function onCustomerRegistered(CustomerRegistered $event): void
    {
        $this->bus->dispatch(new SendAccountEmail((int) $event->user->getId(), AccountEmailType::EmailVerification));
    }

    private function queue(Ride $ride, RideNotificationType $type): void
    {
        $this->bus->dispatch(new SendRideNotification((int) $ride->getId(), $type));
    }
}

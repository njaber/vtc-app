<?php

declare(strict_types=1);

namespace App\Webhook;

use App\Api\View\InvoiceView;
use App\Api\View\MoneyView;
use App\Api\View\RideView;
use App\Billing\Event\InvoiceIssued;
use App\Billing\Event\PaymentRecorded;
use App\Booking\Event\RideAssigned;
use App\Booking\Event\RideBooked;
use App\Booking\Event\RideCancelled;
use App\Booking\Event\RideCompleted;
use App\Booking\Event\RideMarkedNoShow;
use App\Booking\Event\RideStarted;
use App\Entity\Invoice;
use App\Entity\Ride;
use App\Entity\WebhookEventType;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class PublishWebhooks
{
    public function __construct(
        private WebhookPublisher $publisher,
    ) {
    }

    #[AsEventListener]
    public function onRideBooked(RideBooked $event): void
    {
        $this->ride(WebhookEventType::RideBooked, $event->ride);
    }

    #[AsEventListener]
    public function onRideAssigned(RideAssigned $event): void
    {
        $this->ride(WebhookEventType::RideAssigned, $event->ride);
    }

    #[AsEventListener]
    public function onRideStarted(RideStarted $event): void
    {
        $this->ride(WebhookEventType::RideStarted, $event->ride);
    }

    #[AsEventListener]
    public function onRideCompleted(RideCompleted $event): void
    {
        $this->ride(WebhookEventType::RideCompleted, $event->ride);
    }

    #[AsEventListener]
    public function onRideCancelled(RideCancelled $event): void
    {
        $this->ride(WebhookEventType::RideCancelled, $event->ride);
    }

    #[AsEventListener]
    public function onRideMarkedNoShow(RideMarkedNoShow $event): void
    {
        $this->ride(WebhookEventType::RideNoShow, $event->ride);
    }

    #[AsEventListener]
    public function onInvoiceIssued(InvoiceIssued $event): void
    {
        $invoice = $event->invoice;
        $this->publisher->publish(WebhookEventType::InvoiceIssued, self::invoice($invoice), $invoice->getCustomer());
    }

    #[AsEventListener]
    public function onPaymentRecorded(PaymentRecorded $event): void
    {
        $payment = $event->payment;
        $invoice = $payment->getInvoice();

        $this->publisher->publish(WebhookEventType::PaymentRecorded, [
            'payment' => [
                'amount' => MoneyView::of($payment->getAmount()),
                'method' => $payment->getMethod()->value,
                'paidAt' => $payment->getPaidAt(),
            ],
            ...self::invoice($invoice),
        ], $invoice->getCustomer());
    }

    private function ride(WebhookEventType $type, Ride $ride): void
    {
        $this->publisher->publish($type, ['ride' => RideView::of($ride, false)], $ride->getCustomer());
    }

    /**
     * @return array{invoice: InvoiceView, rides: list<string>}
     */
    private static function invoice(Invoice $invoice): array
    {
        return [
            'invoice' => InvoiceView::of($invoice),
            'rides' => array_values(array_map(static fn (Ride $ride): string => $ride->getReference(), $invoice->getRides()->toArray())),
        ];
    }
}

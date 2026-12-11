<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\Event\RideExpenseReviewed;
use App\Booking\Event\RideCancelled;
use App\Booking\Event\RideCompleted;
use App\Booking\Event\RideMarkedNoShow;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class IssueInvoiceWhenRideIsBillable
{
    public function __construct(
        private InvoiceIssuer $issuer,
    ) {
    }

    #[AsEventListener(RideCompleted::class)]
    #[AsEventListener(RideCancelled::class)]
    #[AsEventListener(RideMarkedNoShow::class)]
    #[AsEventListener(RideExpenseReviewed::class)]
    public function __invoke(RideCompleted|RideCancelled|RideMarkedNoShow|RideExpenseReviewed $event): void
    {
        $ride = $event instanceof RideExpenseReviewed ? $event->expense->getRide() : $event->ride;
        if ($ride->isBillable()) {
            $this->issuer->issueFor($ride);
        }
    }
}

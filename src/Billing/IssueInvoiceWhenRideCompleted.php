<?php

declare(strict_types=1);

namespace App\Billing;

use App\Booking\Event\RideCompleted;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final readonly class IssueInvoiceWhenRideCompleted
{
    public function __construct(
        private InvoiceIssuer $issuer,
    ) {
    }

    public function __invoke(RideCompleted $event): void
    {
        $this->issuer->issueFor($event->ride);
    }
}

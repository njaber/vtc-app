<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\Event\InvoiceReminderDue;
use App\Repository\InvoiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final readonly class InvoiceReminders
{
    public function __construct(
        private InvoiceRepository $invoices,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function sendDue(): int
    {
        $now = $this->clock->now();
        $due = array_filter($this->invoices->findDueForReminder($now), static fn ($invoice) => $invoice->isDueForReminder($now));

        foreach ($due as $invoice) {
            $invoice->recordReminder($now);
        }
        $this->entityManager->flush();

        foreach ($due as $invoice) {
            $this->eventDispatcher->dispatch(new InvoiceReminderDue($invoice));
        }

        return \count($due);
    }
}

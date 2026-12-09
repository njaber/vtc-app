<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\Event\InvoiceIssued;
use App\Entity\Invoice;
use App\Entity\Ride;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class InvoiceIssuer
{
    public function __construct(
        private InvoiceNumberGenerator $numbers,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private EventDispatcherInterface $eventDispatcher,
        #[Autowire(env: 'int:APP_VAT_RATE')]
        private int $vatRate,
    ) {
    }

    public function issueFor(Ride $ride): Invoice
    {
        if (null !== $ride->getInvoice()) {
            return $ride->getInvoice();
        }

        $issuedAt = $this->clock->now();
        $invoice = new Invoice($this->numbers->next($issuedAt), $ride, $this->vatRate, $issuedAt);

        $this->entityManager->persist($invoice);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new InvoiceIssued($invoice));

        return $invoice;
    }
}

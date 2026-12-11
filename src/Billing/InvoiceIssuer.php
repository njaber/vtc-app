<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\Event\InvoiceIssued;
use App\Entity\BusinessAccount;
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

    public function issueFor(Ride $ride): ?Invoice
    {
        if (null !== $ride->getInvoice() || null !== $ride->getCustomer()->getBusinessAccount() || $ride->hasPendingExpenses()) {
            return $ride->getInvoice();
        }

        $issuedAt = $this->clock->now();

        return $this->issue(Invoice::forRide($this->numbers->next($issuedAt), $ride, $this->vatRate, $issuedAt));
    }

    /**
     * @param list<Ride> $rides
     */
    public function issueForBusinessAccount(BusinessAccount $account, array $rides, string $period): Invoice
    {
        $issuedAt = $this->clock->now();

        return $this->issue(Invoice::forBusinessAccount($this->numbers->next($issuedAt), $account, $rides, $period, $this->vatRate, $issuedAt));
    }

    private function issue(Invoice $invoice): Invoice
    {
        $this->entityManager->persist($invoice);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new InvoiceIssued($invoice));

        return $invoice;
    }
}

<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\Event\CreditNoteIssued;
use App\Billing\OnlinePayment\OnlinePaymentFailed;
use App\Entity\CreditNote;
use App\Entity\Invoice;
use App\Entity\PaymentMethod;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

final readonly class CreditNoteIssuer
{
    public function __construct(
        private InvoiceNumberGenerator $numbers,
        private PaymentRefunder $refunder,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
    ) {
    }

    public function cancel(Invoice $invoice, string $reason): CreditNote
    {
        $issuedAt = $this->clock->now();
        $creditNote = $invoice->cancel($this->numbers->nextCreditNote($issuedAt), $reason, $issuedAt);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new CreditNoteIssued($creditNote));

        foreach ($invoice->getPayments() as $payment) {
            if (PaymentMethod::Online !== $payment->getMethod() || $payment->isRefunded()) {
                continue;
            }

            try {
                $this->refunder->refund($payment);
            } catch (OnlinePaymentFailed $e) {
                $this->logger->error('Remboursement en ligne du paiement {reference} (facture {number}) impossible : {reason}', [
                    'reference' => $payment->getReference(),
                    'number' => $invoice->getNumber(),
                    'reason' => $e->getMessage(),
                ]);
            }
        }

        return $creditNote;
    }
}

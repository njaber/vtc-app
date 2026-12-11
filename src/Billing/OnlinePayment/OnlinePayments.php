<?php

declare(strict_types=1);

namespace App\Billing\OnlinePayment;

use App\Billing\InvalidPayment;
use App\Billing\PaymentData;
use App\Billing\PaymentRecorder;
use App\Entity\PaymentMethod;
use App\Repository\InvoiceRepository;
use App\Repository\PaymentRepository;
use Psr\Log\LoggerInterface;

final readonly class OnlinePayments
{
    public function __construct(
        private InvoiceRepository $invoices,
        private PaymentRepository $payments,
        private PaymentRecorder $recorder,
        private LoggerInterface $logger,
    ) {
    }

    public function record(CompletedCheckout $checkout): bool
    {
        if (null !== $this->payments->findOneBy(['reference' => $checkout->reference])) {
            return false;
        }

        if (CheckoutPurpose::Invoice !== $checkout->purpose) {
            throw new \InvalidArgumentException('Ce paiement ne règle pas une facture.');
        }

        $invoice = $this->invoices->find($checkout->subjectId);
        if (null === $invoice) {
            $this->logger->error('Paiement en ligne {reference} pour une facture inconnue ({invoice}).', ['reference' => $checkout->reference, 'invoice' => $checkout->subjectId]);

            return false;
        }

        $data = new PaymentData();
        $data->amountCents = $checkout->amountCents;
        $data->method = PaymentMethod::Online;
        $data->paidAt = $checkout->paidAt;
        $data->reference = $checkout->reference;

        try {
            $this->recorder->record($invoice, $data);
        } catch (InvalidPayment $e) {
            $this->logger->critical('Paiement en ligne {reference} refusé sur la facture {number} : {reason}. Remboursement à prévoir.', [
                'reference' => $checkout->reference,
                'number' => $invoice->getNumber(),
                'reason' => $e->getMessage(),
            ]);

            return false;
        }

        return true;
    }
}

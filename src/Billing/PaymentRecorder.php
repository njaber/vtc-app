<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\Event\PaymentRecorded;
use App\Entity\Invoice;
use App\Entity\Payment;
use App\Shared\Money;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final readonly class PaymentRecorder
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    public function record(Invoice $invoice, PaymentData $data): Payment
    {
        if (null === $data->amountCents || null === $data->method || null === $data->paidAt) {
            throw new \InvalidArgumentException('Paiement incomplet.');
        }

        $payment = $invoice->recordPayment(
            Money::fromCents($data->amountCents),
            $data->method,
            $data->paidAt,
            $data->reference,
            $this->clock->now(),
        );

        $this->entityManager->flush();
        $this->dispatcher->dispatch(new PaymentRecorded($payment));

        return $payment;
    }
}

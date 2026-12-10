<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\OnlinePayment\PaymentGateway;
use App\Entity\Payment;
use App\Entity\PaymentMethod;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class PaymentRefunder
{
    public function __construct(
        private PaymentGateway $gateway,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function refund(Payment $payment): void
    {
        if ($payment->isRefunded() || !$payment->getInvoice()->isCancelled()) {
            throw InvalidPayment::notRefundable($payment);
        }

        $reference = PaymentMethod::Online === $payment->getMethod()
            ? $this->gateway->refund((string) $payment->getReference(), $payment->getAmount())
            : null;

        $payment->refund($this->clock->now(), $reference);
        $this->entityManager->flush();
    }
}

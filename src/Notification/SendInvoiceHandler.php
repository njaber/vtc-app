<?php

declare(strict_types=1);

namespace App\Notification;

use App\Notification\Message\SendInvoice;
use App\Repository\InvoiceRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendInvoiceHandler
{
    public function __construct(
        private InvoiceRepository $invoices,
        private Mailer $mailer,
    ) {
    }

    public function __invoke(SendInvoice $message): void
    {
        $invoice = $this->invoices->find($message->invoiceId);

        if (null === $invoice) {
            return;
        }

        if ($message->reminder) {
            $this->mailer->sendInvoiceReminder($invoice);
        } else {
            $this->mailer->sendInvoice($invoice);
        }
    }
}

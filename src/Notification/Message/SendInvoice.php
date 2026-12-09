<?php

declare(strict_types=1);

namespace App\Notification\Message;

final readonly class SendInvoice implements AsyncMessage
{
    public function __construct(
        public int $invoiceId,
        public bool $reminder = false,
    ) {
    }
}

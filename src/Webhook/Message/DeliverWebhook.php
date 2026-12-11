<?php

declare(strict_types=1);

namespace App\Webhook\Message;

use App\Notification\Message\AsyncMessage;

final readonly class DeliverWebhook implements AsyncMessage
{
    public function __construct(
        public int $deliveryId,
    ) {
    }
}

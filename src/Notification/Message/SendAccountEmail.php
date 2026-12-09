<?php

declare(strict_types=1);

namespace App\Notification\Message;

final readonly class SendAccountEmail implements AsyncMessage
{
    public function __construct(
        public int $userId,
        public AccountEmailType $type,
    ) {
    }
}

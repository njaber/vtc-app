<?php

declare(strict_types=1);

namespace App\Notification\Message;

final readonly class SendDriverStatement implements AsyncMessage
{
    public function __construct(
        public int $statementId,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Notification\Message;

final readonly class SendDriverDocumentAlert implements AsyncMessage
{
    public function __construct(
        public int $documentId,
    ) {
    }
}

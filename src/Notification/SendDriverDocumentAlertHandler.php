<?php

declare(strict_types=1);

namespace App\Notification;

use App\Notification\Message\SendDriverDocumentAlert;
use App\Repository\DriverDocumentRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendDriverDocumentAlertHandler
{
    public function __construct(
        private DriverDocumentRepository $documents,
        private Mailer $mailer,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SendDriverDocumentAlert $message): void
    {
        $document = $this->documents->find($message->documentId);

        if (null !== $document) {
            $this->mailer->sendDriverDocumentAlert($document, $this->clock->now());
        }
    }
}

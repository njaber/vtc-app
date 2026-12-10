<?php

declare(strict_types=1);

namespace App\Notification;

use App\Notification\Message\SendCreditNote;
use App\Repository\CreditNoteRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendCreditNoteHandler
{
    public function __construct(
        private CreditNoteRepository $creditNotes,
        private Mailer $mailer,
    ) {
    }

    public function __invoke(SendCreditNote $message): void
    {
        $creditNote = $this->creditNotes->find($message->creditNoteId);

        if (null !== $creditNote) {
            $this->mailer->sendCreditNote($creditNote);
        }
    }
}

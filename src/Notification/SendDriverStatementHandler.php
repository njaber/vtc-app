<?php

declare(strict_types=1);

namespace App\Notification;

use App\Notification\Message\SendDriverStatement;
use App\Repository\DriverStatementRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendDriverStatementHandler
{
    public function __construct(
        private DriverStatementRepository $statements,
        private Mailer $mailer,
    ) {
    }

    public function __invoke(SendDriverStatement $message): void
    {
        $statement = $this->statements->find($message->statementId);

        if (null !== $statement) {
            $this->mailer->sendDriverStatement($statement);
        }
    }
}

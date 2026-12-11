<?php

declare(strict_types=1);

namespace App\Notification;

use App\Notification\Message\SendQuote;
use App\Quoting\QuoteLinks;
use App\Repository\QuoteRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendQuoteHandler
{
    public function __construct(
        private QuoteRepository $quotes,
        private QuoteLinks $links,
        private Mailer $mailer,
    ) {
    }

    public function __invoke(SendQuote $message): void
    {
        $quote = $this->quotes->find($message->quoteId);

        if (null !== $quote) {
            $this->mailer->sendQuote($quote, $this->links->publicUrl($quote));
        }
    }
}

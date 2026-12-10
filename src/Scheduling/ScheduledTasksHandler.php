<?php

declare(strict_types=1);

namespace App\Scheduling;

use App\Billing\InvoiceReminders;
use App\Billing\MonthlyInvoicing;
use App\Booking\RideReminders;
use App\Rating\RatingRequests;
use App\Repository\ApiTokenRepository;
use App\Scheduling\Message\IssueMonthlyInvoices;
use App\Scheduling\Message\PurgeExpiredApiTokens;
use App\Scheduling\Message\SendInvoiceReminders;
use App\Scheduling\Message\SendRatingRequests;
use App\Scheduling\Message\SendRideReminders;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

final readonly class ScheduledTasksHandler
{
    public function __construct(
        private RideReminders $rideReminders,
        private InvoiceReminders $invoiceReminders,
        private MonthlyInvoicing $monthlyInvoicing,
        private RatingRequests $ratingRequests,
        private ApiTokenRepository $apiTokens,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    #[AsMessageHandler]
    public function sendRideReminders(SendRideReminders $message): void
    {
        $this->logger->info('{count} rappel(s) de course envoyé(s).', ['count' => $this->rideReminders->sendDue()]);
    }

    #[AsMessageHandler]
    public function issueMonthlyInvoices(IssueMonthlyInvoices $message): void
    {
        $this->logger->info('{count} facture(s) mensuelle(s) émise(s).', ['count' => \count($this->monthlyInvoicing->issueForPastMonths())]);
    }

    #[AsMessageHandler]
    public function sendInvoiceReminders(SendInvoiceReminders $message): void
    {
        $this->logger->info('{count} relance(s) de facture envoyée(s).', ['count' => $this->invoiceReminders->sendDue()]);
    }

    #[AsMessageHandler]
    public function sendRatingRequests(SendRatingRequests $message): void
    {
        $this->logger->info('{count} demande(s) d\'avis envoyée(s).', ['count' => $this->ratingRequests->sendDue()]);
    }

    #[AsMessageHandler]
    public function purgeExpiredApiTokens(PurgeExpiredApiTokens $message): void
    {
        $this->logger->info('{count} jeton(s) d\'API expiré(s) supprimé(s).', ['count' => $this->apiTokens->deleteExpiredBefore($this->clock->now())]);
    }
}

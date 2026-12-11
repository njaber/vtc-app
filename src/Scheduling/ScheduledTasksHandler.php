<?php

declare(strict_types=1);

namespace App\Scheduling;

use App\Audit\AuditTrail;
use App\Billing\InvoiceReminders;
use App\Billing\MonthlyInvoicing;
use App\Booking\RecurringRides;
use App\Booking\RideReminders;
use App\Compliance\DriverDocuments;
use App\Fleet\VehicleMaintenance;
use App\Payroll\DriverStatements;
use App\Quoting\QuoteResponses;
use App\Rating\RatingRequests;
use App\Repository\ApiTokenRepository;
use App\Repository\AuditLogRepository;
use App\Repository\WebhookDeliveryRepository;
use App\Scheduling\Message\ExpireQuotes;
use App\Scheduling\Message\GenerateRecurringRides;
use App\Scheduling\Message\IssueDriverStatements;
use App\Scheduling\Message\IssueMonthlyInvoices;
use App\Scheduling\Message\PurgeExpiredApiTokens;
use App\Scheduling\Message\PurgeHistory;
use App\Scheduling\Message\SendDocumentExpiryAlerts;
use App\Scheduling\Message\SendInvoiceReminders;
use App\Scheduling\Message\SendMaintenanceAlerts;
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
        private DriverStatements $driverStatements,
        private RecurringRides $recurringRides,
        private RatingRequests $ratingRequests,
        private DriverDocuments $driverDocuments,
        private VehicleMaintenance $vehicleMaintenance,
        private QuoteResponses $quotes,
        private ApiTokenRepository $apiTokens,
        private AuditLogRepository $auditLogs,
        private WebhookDeliveryRepository $webhookDeliveries,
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
    public function generateRecurringRides(GenerateRecurringRides $message): void
    {
        $this->logger->info('{count} course(s) récurrente(s) créée(s).', ['count' => $this->recurringRides->generateDue()]);
    }

    #[AsMessageHandler]
    public function issueDriverStatements(IssueDriverStatements $message): void
    {
        $issued = $this->driverStatements->issueForMonth($this->driverStatements->previousMonth());
        $this->logger->info('{count} relevé(s) chauffeur émis.', ['count' => \count($issued)]);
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
    public function sendDocumentExpiryAlerts(SendDocumentExpiryAlerts $message): void
    {
        $this->logger->info('{count} alerte(s) d\'expiration de document envoyée(s).', ['count' => $this->driverDocuments->sendExpiryAlerts()]);
    }

    #[AsMessageHandler]
    public function sendMaintenanceAlerts(SendMaintenanceAlerts $message): void
    {
        $this->logger->info('{count} alerte(s) d\'entretien envoyée(s).', ['count' => $this->vehicleMaintenance->sendDueAlerts()]);
    }

    #[AsMessageHandler]
    public function expireQuotes(ExpireQuotes $message): void
    {
        $this->logger->info('{count} devis expiré(s).', ['count' => $this->quotes->expireDue()]);
    }

    #[AsMessageHandler]
    public function purgeHistory(PurgeHistory $message): void
    {
        $now = $this->clock->now();
        $this->logger->info('{audit} entrée(s) du journal et {webhooks} livraison(s) de webhook supprimée(s).', [
            'audit' => $this->auditLogs->deleteBefore($now->modify(AuditTrail::RETENTION)),
            'webhooks' => $this->webhookDeliveries->deleteBefore($now->modify(WebhookDeliveryRepository::RETENTION)),
        ]);
    }

    #[AsMessageHandler]
    public function purgeExpiredApiTokens(PurgeExpiredApiTokens $message): void
    {
        $this->logger->info('{count} jeton(s) d\'API expiré(s) supprimé(s).', ['count' => $this->apiTokens->deleteExpiredBefore($this->clock->now())]);
    }
}

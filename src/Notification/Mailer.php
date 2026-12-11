<?php

declare(strict_types=1);

namespace App\Notification;

use App\Billing\Company;
use App\Billing\InvoicePdf;
use App\Entity\CreditNote;
use App\Entity\Driver;
use App\Entity\DriverDocument;
use App\Entity\DriverDocumentStatus;
use App\Entity\DriverStatement;
use App\Entity\Invoice;
use App\Entity\MaintenanceItem;
use App\Entity\MaintenanceStatus;
use App\Entity\Quote;
use App\Entity\Ride;
use App\Entity\User;
use App\Notification\Message\RideNotificationType;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

final readonly class Mailer
{
    public function __construct(
        private MailerInterface $mailer,
        private InvoicePdf $invoicePdf,
        private Company $company,
        #[Autowire(env: 'APP_MAILER_FROM')]
        private string $fromAddress,
    ) {
    }

    public function sendRideNotification(Ride $ride, RideNotificationType $type): void
    {
        match ($type) {
            RideNotificationType::Booked => $this->sendBookingConfirmation($ride),
            RideNotificationType::Assigned => $this->sendAssignment($ride),
            RideNotificationType::Cancelled => $this->sendCancellation($ride),
            RideNotificationType::Reminder => $this->sendReminder($ride),
            RideNotificationType::RatingRequest => $this->sendRatingRequest($ride),
        };
    }

    public function sendDriverStatement(DriverStatement $statement): void
    {
        $driver = $statement->getDriver();
        if (null === $driver->getEmail()) {
            return;
        }

        $this->send(
            new Address($driver->getEmail(), $driver->getFullName()),
            \sprintf('Votre relevé de %s', $statement->getMonthLabel()),
            'email/driver_statement.html.twig',
            ['statement' => $statement],
            [$this->invoicePdf->driverStatementFilename($statement) => $this->invoicePdf->renderDriverStatement($statement)],
        );
    }

    public function sendDriverDocumentAlert(DriverDocument $document, \DateTimeImmutable $now): void
    {
        $driver = $document->getDriver();
        if (null === $driver->getEmail()) {
            return;
        }
        $expired = DriverDocumentStatus::Expired === $document->statusOn($now);

        $this->send(
            new Address($driver->getEmail(), $driver->getFullName()),
            \sprintf('%s : %s le %s', $document->getType()->label(), $expired ? 'expiré' : 'expire', $document->getExpiresOn()->format('d/m/Y')),
            'email/driver_document_expiring.html.twig',
            ['document' => $document, 'expired' => $expired],
            cc: new Address($this->company->email, $this->company->name),
        );
    }

    public function sendMaintenanceAlert(MaintenanceItem $item, ?Driver $driver, \DateTimeImmutable $now): void
    {
        $vehicle = $item->getVehicle();
        $overdue = MaintenanceStatus::Overdue === $item->statusOn($now);

        $this->send(
            new Address($this->company->email, $this->company->name),
            \sprintf('%s %s : %s %s', $vehicle->getModel(), $vehicle->getLicensePlate(), mb_lcfirst($item->getType()->label()), $overdue ? 'en retard' : 'à prévoir'),
            'email/maintenance_due.html.twig',
            ['item' => $item, 'vehicle' => $vehicle, 'driver' => $driver, 'overdue' => $overdue],
            cc: null === $driver?->getEmail() ? null : new Address($driver->getEmail(), $driver->getFullName()),
        );
    }

    public function sendQuote(Quote $quote, string $responseUrl): void
    {
        $this->send(
            new Address($quote->getEmail(), $quote->getFullName()),
            \sprintf('Votre devis %s', $quote->getNumber()),
            'email/quote_issued.html.twig',
            ['quote' => $quote, 'responseUrl' => $responseUrl],
            [$this->invoicePdf->quoteFilename($quote) => $this->invoicePdf->renderQuote($quote)],
        );
    }

    public function sendInvoice(Invoice $invoice): void
    {
        $this->send(
            new Address($invoice->getBilledEmail(), $invoice->getBilledName()),
            \sprintf('Votre facture %s', $invoice->getNumber()),
            'email/invoice_issued.html.twig',
            ['invoice' => $invoice],
            [$this->invoicePdf->filename($invoice) => $this->invoicePdf->render($invoice)],
        );
    }

    public function sendInvoiceReminder(Invoice $invoice): void
    {
        $this->send(
            new Address($invoice->getBilledEmail(), $invoice->getBilledName()),
            \sprintf('Rappel : facture %s en attente de règlement', $invoice->getNumber()),
            'email/invoice_reminder.html.twig',
            ['invoice' => $invoice],
            [$this->invoicePdf->filename($invoice) => $this->invoicePdf->render($invoice)],
        );
    }

    public function sendCreditNote(CreditNote $creditNote): void
    {
        $this->send(
            new Address($creditNote->getBilledEmail(), $creditNote->getBilledName()),
            \sprintf('Avoir %s : annulation de la facture %s', $creditNote->getNumber(), $creditNote->getInvoice()->getNumber()),
            'email/credit_note_issued.html.twig',
            ['creditNote' => $creditNote],
            [$this->invoicePdf->creditNoteFilename($creditNote) => $this->invoicePdf->renderCreditNote($creditNote)],
        );
    }

    public function sendPasswordReset(User $user, string $resetUrl): void
    {
        $this->send(
            new Address($user->getEmail()),
            'Réinitialisation de votre mot de passe',
            'email/password_reset.html.twig',
            ['resetUrl' => $resetUrl],
        );
    }

    public function sendEmailVerification(User $user, string $verificationUrl): void
    {
        $this->send(
            new Address($user->getEmail(), (string) $user->getCustomer()?->getFullName()),
            'Confirmez votre adresse e-mail',
            'email/verify_email.html.twig',
            ['user' => $user, 'verificationUrl' => $verificationUrl],
        );
    }

    private function sendRatingRequest(Ride $ride): void
    {
        $customer = $ride->getCustomer();
        $this->send(
            new Address((string) $customer->getEmail(), $customer->getFullName()),
            \sprintf('Comment s\'est passée votre course du %s ?', $ride->getPickupAt()->format('d/m')),
            'email/rating_request.html.twig',
            ['ride' => $ride],
        );
    }

    private function sendReminder(Ride $ride): void
    {
        $customer = $ride->getCustomer();
        $this->send(
            new Address((string) $customer->getEmail(), $customer->getFullName()),
            \sprintf('Rappel : votre course du %s à %s', $ride->getPickupAt()->format('d/m'), $ride->getPickupAt()->format('H:i')),
            'email/ride_reminder.html.twig',
            ['ride' => $ride],
        );
    }

    private function sendBookingConfirmation(Ride $ride): void
    {
        $customer = $ride->getCustomer();
        $this->send(
            new Address((string) $customer->getEmail(), $customer->getFullName()),
            \sprintf('Réservation confirmée — course %s', $ride->getReference()),
            'email/ride_booked.html.twig',
            ['ride' => $ride],
        );
    }

    private function sendAssignment(Ride $ride): void
    {
        $customer = $ride->getCustomer();
        $this->send(
            new Address((string) $customer->getEmail(), $customer->getFullName()),
            \sprintf('Votre chauffeur pour la course %s', $ride->getReference()),
            'email/ride_assigned_customer.html.twig',
            ['ride' => $ride],
        );

        $driver = $ride->getDriver();
        if (null !== $driver?->getEmail()) {
            $this->send(
                new Address($driver->getEmail(), $driver->getFullName()),
                \sprintf('Nouvelle course %s le %s', $ride->getReference(), $ride->getPickupAt()->format('d/m à H:i')),
                'email/ride_assigned_driver.html.twig',
                ['ride' => $ride],
            );
        }
    }

    private function sendCancellation(Ride $ride): void
    {
        $customer = $ride->getCustomer();
        $this->send(
            new Address((string) $customer->getEmail(), $customer->getFullName()),
            \sprintf('Course %s annulée', $ride->getReference()),
            'email/ride_cancelled.html.twig',
            ['ride' => $ride, 'recipient' => 'customer'],
        );

        $driver = $ride->getDriver();
        if (null !== $driver?->getEmail()) {
            $this->send(
                new Address($driver->getEmail(), $driver->getFullName()),
                \sprintf('Course %s annulée', $ride->getReference()),
                'email/ride_cancelled.html.twig',
                ['ride' => $ride, 'recipient' => 'driver'],
            );
        }
    }

    /**
     * @param array<string, mixed>  $context
     * @param array<string, string> $pdfAttachments filename => PDF content
     */
    private function send(Address $to, string $subject, string $template, array $context, array $pdfAttachments = [], ?Address $cc = null): void
    {
        $email = new TemplatedEmail()
            ->from(new Address($this->fromAddress, 'VTC Manager'))
            ->to($to)
            ->subject($subject)
            ->htmlTemplate($template)
            ->context($context);

        if (null !== $cc) {
            $email->cc($cc);
        }

        foreach ($pdfAttachments as $filename => $content) {
            $email->attach($content, $filename, 'application/pdf');
        }

        $this->mailer->send($email);
    }
}

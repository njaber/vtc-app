<?php

declare(strict_types=1);

namespace App\Audit;

use App\Billing\Event\CreditNoteIssued;
use App\Billing\Event\InvoiceIssued;
use App\Billing\Event\PaymentRecorded;
use App\Billing\Event\RideExpenseDeclared;
use App\Billing\Event\RideExpenseReviewed;
use App\Booking\Event\RideAssigned;
use App\Booking\Event\RideBooked;
use App\Booking\Event\RideCancelled;
use App\Booking\Event\RideCompleted;
use App\Booking\Event\RideMarkedNoShow;
use App\Booking\Event\RideStarted;
use App\Entity\Ride;
use App\Entity\User;
use App\Fleet\Event\MaintenanceCompleted;
use App\Fleet\Event\VehicleServiceChanged;
use App\Payroll\Event\DriverStatementIssued;
use App\Quoting\Event\QuoteIssued;
use App\Security\Event\TwoFactorChanged;
use App\Tipping\Event\TipReceived;
use Scheb\TwoFactorBundle\Security\Http\Authenticator\TwoFactorAuthenticator;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvent;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Authenticator\RememberMeAuthenticator;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final readonly class RecordAuditTrail
{
    private const string FIREWALL = 'main';

    public function __construct(
        private AuditTrail $trail,
    ) {
    }

    #[AsEventListener]
    public function onRideBooked(RideBooked $event): void
    {
        $ride = $event->ride;
        $this->ride('ride.booked', $ride, \sprintf('Course %s réservée pour %s (%s, %s)', $ride->getReference(), $ride->getCustomer()->getFullName(), $ride->getPickupAt()->format('d/m/Y H:i'), $ride->getPrice()->format()));
    }

    #[AsEventListener]
    public function onRideAssigned(RideAssigned $event): void
    {
        $ride = $event->ride;
        $this->ride('ride.assigned', $ride, \sprintf('Course %s affectée à %s', $ride->getReference(), $ride->getDriver()?->getFullName() ?? '?'));
    }

    #[AsEventListener]
    public function onRideStarted(RideStarted $event): void
    {
        $this->ride('ride.started', $event->ride, \sprintf('Course %s démarrée', $event->ride->getReference()));
    }

    #[AsEventListener]
    public function onRideCompleted(RideCompleted $event): void
    {
        $ride = $event->ride;
        $this->ride('ride.completed', $ride, \sprintf('Course %s terminée (%s)', $ride->getReference(), $ride->getPrice()->format()));
    }

    #[AsEventListener]
    public function onRideCancelled(RideCancelled $event): void
    {
        $ride = $event->ride;
        $this->ride('ride.cancelled', $ride, $ride->isChargedWithoutService()
            ? \sprintf('Course %s annulée tardivement (frais de %s)', $ride->getReference(), $ride->getCancellationFee()->format())
            : \sprintf('Course %s annulée', $ride->getReference()));
    }

    #[AsEventListener]
    public function onRideMarkedNoShow(RideMarkedNoShow $event): void
    {
        $ride = $event->ride;
        $this->ride('ride.no_show', $ride, \sprintf('Client absent pour la course %s (frais de %s)', $ride->getReference(), $ride->getCancellationFee()->format()));
    }

    #[AsEventListener]
    public function onRideExpenseDeclared(RideExpenseDeclared $event): void
    {
        $expense = $event->expense;
        $this->trail->record('expense.declared', \sprintf('%s de %s déclaré sur la course %s', $expense->getType()->label(), $expense->getAmount()->format(), $expense->getRide()->getReference()), AuditSubject::of('ride', $expense->getRide()->getId()));
    }

    #[AsEventListener]
    public function onRideExpenseReviewed(RideExpenseReviewed $event): void
    {
        $expense = $event->expense;
        $this->trail->record(
            $expense->isApproved() ? 'expense.approved' : 'expense.rejected',
            \sprintf('%s de %s %s sur la course %s', $expense->getType()->label(), $expense->getAmount()->format(), $expense->isApproved() ? 'validé' : 'refusé', $expense->getRide()->getReference()),
            AuditSubject::of('ride', $expense->getRide()->getId()),
            null === $expense->getRejectionReason() ? [] : ['reason' => $expense->getRejectionReason()],
        );
    }

    #[AsEventListener]
    public function onTipReceived(TipReceived $event): void
    {
        $tip = $event->tip;
        $this->trail->record('tip.received', \sprintf('Pourboire de %s pour %s (course %s)', $tip->getAmount()->format(), $tip->getDriver()->getFullName(), $tip->getRide()->getReference()), AuditSubject::of('ride', $tip->getRide()->getId()), actor: (string) $tip->getRide()->getCustomer()->getEmail());
    }

    #[AsEventListener]
    public function onVehicleServiceChanged(VehicleServiceChanged $event): void
    {
        $vehicle = $event->vehicle;
        $this->trail->record(
            $vehicle->isOutOfService() ? 'vehicle.out_of_service' : 'vehicle.back_in_service',
            $vehicle->isOutOfService()
                ? \sprintf('Véhicule %s immobilisé : %s', $vehicle->getLicensePlate(), $vehicle->getOutOfServiceReason())
                : \sprintf('Véhicule %s remis en service', $vehicle->getLicensePlate()),
            AuditSubject::of('vehicle', $vehicle->getId()),
            $vehicle->isOutOfService() ? ['rides_to_reassign' => $event->ridesToReassign] : [],
        );
    }

    #[AsEventListener]
    public function onMaintenanceCompleted(MaintenanceCompleted $event): void
    {
        $item = $event->item;
        $this->trail->record('vehicle.maintenance_done', \sprintf('%s faite sur %s', $item->getType()->label(), $item->getVehicle()->getLicensePlate()), AuditSubject::of('vehicle', $item->getVehicle()->getId()));
    }

    #[AsEventListener]
    public function onInvoiceIssued(InvoiceIssued $event): void
    {
        $invoice = $event->invoice;
        $this->trail->record('invoice.issued', \sprintf('Facture %s émise pour %s (%s)', $invoice->getNumber(), $invoice->getBilledName(), $invoice->getTotalIncludingTax()->format()), AuditSubject::of('invoice', $invoice->getId()));
    }

    #[AsEventListener]
    public function onCreditNoteIssued(CreditNoteIssued $event): void
    {
        $creditNote = $event->creditNote;
        $this->trail->record('credit_note.issued', \sprintf('Avoir %s émis : facture %s annulée', $creditNote->getNumber(), $creditNote->getInvoice()->getNumber()), AuditSubject::of('invoice', $creditNote->getInvoice()->getId()));
    }

    #[AsEventListener]
    public function onPaymentRecorded(PaymentRecorded $event): void
    {
        $payment = $event->payment;
        $this->trail->record('payment.recorded', \sprintf('Paiement de %s (%s) sur la facture %s', $payment->getAmount()->format(), $payment->getMethod()->label(), $payment->getInvoice()->getNumber()), AuditSubject::of('invoice', $payment->getInvoice()->getId()));
    }

    #[AsEventListener]
    public function onQuoteIssued(QuoteIssued $event): void
    {
        $quote = $event->quote;
        $this->trail->record('quote.issued', \sprintf('Devis %s envoyé à %s (%s)', $quote->getNumber(), $quote->getFullName(), $quote->getTotalIncludingTax()->format()), AuditSubject::of('quote', $quote->getId()));
    }

    #[AsEventListener]
    public function onDriverStatementIssued(DriverStatementIssued $event): void
    {
        $statement = $event->statement;
        $this->trail->record('statement.issued', \sprintf('Relevé %s émis pour %s (%s)', $statement->getNumber(), $statement->getDriverName(), $statement->getMonthLabel()), AuditSubject::of('driver', $statement->getDriver()->getId()));
    }

    #[AsEventListener]
    public function onTwoFactorChanged(TwoFactorChanged $event): void
    {
        $this->trail->record(
            $event->enabled ? 'security.2fa_enabled' : 'security.2fa_disabled',
            $event->enabled ? 'Double authentification activée' : 'Double authentification désactivée',
            AuditSubject::of('user', $event->user->getId()),
            actor: $event->user->getEmail(),
        );
    }

    #[AsEventListener]
    public function onLoginSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (self::FIREWALL !== $event->getFirewallName() || !$user instanceof User || $event->getAuthenticator() instanceof TwoFactorAuthenticator) {
            return;
        }

        $rememberMe = $event->getAuthenticator() instanceof RememberMeAuthenticator;
        $this->trail->record(
            'security.login',
            $rememberMe ? 'Connexion par cookie « Rester connecté »' : 'Connexion par mot de passe',
            AuditSubject::of('user', $user->getId()),
            ['method' => $rememberMe ? 'remember_me' : 'password'],
            $user->getEmail(),
        );
    }

    #[AsEventListener]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if (self::FIREWALL !== $event->getFirewallName() || $event->getAuthenticator() instanceof TwoFactorAuthenticator) {
            return;
        }

        $identifier = $event->getRequest()->getPayload()->get('_username');
        $this->trail->record(
            'security.login_failed',
            'Échec de connexion',
            actor: \is_string($identifier) ? mb_substr(mb_strtolower($identifier), 0, 180) : null,
        );
    }

    #[AsEventListener(event: TwoFactorAuthenticationEvents::COMPLETE)]
    public function onTwoFactorComplete(TwoFactorAuthenticationEvent $event): void
    {
        $user = $event->getToken()->getUser();
        if ($user instanceof User) {
            $this->trail->record('security.2fa_passed', 'Code de vérification accepté', AuditSubject::of('user', $user->getId()), actor: $user->getEmail());
        }
    }

    #[AsEventListener(event: TwoFactorAuthenticationEvents::FAILURE)]
    public function onTwoFactorFailure(TwoFactorAuthenticationEvent $event): void
    {
        $user = $event->getToken()->getUser();
        if ($user instanceof User) {
            $this->trail->record('security.2fa_failed', 'Code de vérification refusé', AuditSubject::of('user', $user->getId()), actor: $user->getEmail());
        }
    }

    private function ride(string $action, Ride $ride, string $summary): void
    {
        $this->trail->record($action, $summary, AuditSubject::of('ride', $ride->getId()), ['status' => $ride->getStatus()->value]);
    }
}

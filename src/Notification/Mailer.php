<?php

declare(strict_types=1);

namespace App\Notification;

use App\Entity\Invoice;
use App\Entity\Ride;
use App\Notification\Message\RideNotificationType;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

final readonly class Mailer
{
    public function __construct(
        private MailerInterface $mailer,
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
        };
    }

    public function sendInvoice(Invoice $invoice): void
    {
        $this->send(
            new Address($invoice->getBilledEmail(), $invoice->getBilledName()),
            \sprintf('Votre facture %s', $invoice->getNumber()),
            'email/invoice_issued.html.twig',
            ['invoice' => $invoice],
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
     * @param array<string, mixed> $context
     */
    private function send(Address $to, string $subject, string $template, array $context): void
    {
        $this->mailer->send(
            (new TemplatedEmail())
                ->from(new Address($this->fromAddress, 'VTC Manager'))
                ->to($to)
                ->subject($subject)
                ->htmlTemplate($template)
                ->context($context),
        );
    }
}

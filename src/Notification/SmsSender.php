<?php

declare(strict_types=1);

namespace App\Notification;

use App\Entity\Ride;
use App\Notification\Message\RideNotificationType;
use Psr\Log\LoggerInterface;
use Symfony\Component\Notifier\Exception\ExceptionInterface;
use Symfony\Component\Notifier\Message\SmsMessage;
use Symfony\Component\Notifier\TexterInterface;

final readonly class SmsSender
{
    public function __construct(
        private TexterInterface $texter,
        private LoggerInterface $logger,
    ) {
    }

    public function sendRideNotification(Ride $ride, RideNotificationType $type): int
    {
        $customer = $ride->getCustomer();
        $driver = $ride->getDriver();
        $messages = [];

        if ($customer->acceptsSms()) {
            $text = self::customerText($ride, $type);
            if (null !== $text) {
                $messages[] = [$customer->getPhone(), $text];
            }
        }
        if (null !== $driver) {
            $text = self::driverText($ride, $type);
            if (null !== $text) {
                $messages[] = [$driver->getPhone(), $text];
            }
        }

        $sent = 0;
        foreach ($messages as [$phone, $text]) {
            $sent += (int) $this->send($phone, $text, $ride);
        }

        return $sent;
    }

    public static function customerText(Ride $ride, RideNotificationType $type): ?string
    {
        $when = $ride->getPickupAt()->format('d/m à H:i');

        return match ($type) {
            RideNotificationType::Assigned => \sprintf(
                'VTC Manager : %s vous prendra en charge le %s%s. Course %s.',
                $ride->getDriver()?->getFirstName() ?? 'votre chauffeur',
                $when,
                null === $ride->getVehicle() ? '' : \sprintf(' (%s, %s)', $ride->getVehicle()->getModel(), $ride->getVehicle()->getLicensePlate()),
                $ride->getReference(),
            ),
            RideNotificationType::Reminder => \sprintf('VTC Manager : rappel, course %s le %s au départ de %s.', $ride->getReference(), $when, $ride->getPickupAddress()),
            RideNotificationType::Cancelled => \sprintf('VTC Manager : votre course %s du %s est annulée.', $ride->getReference(), $when),
            default => null,
        };
    }

    public static function driverText(Ride $ride, RideNotificationType $type): ?string
    {
        $when = $ride->getPickupAt()->format('d/m à H:i');

        return match ($type) {
            RideNotificationType::Assigned => \sprintf('Nouvelle course %s le %s : %s → %s, %s, %s.', $ride->getReference(), $when, $ride->getPickupAddress(), $ride->getDropoffAddress(), $ride->getCustomer()->getFullName(), $ride->getCustomer()->getPhone()),
            RideNotificationType::Cancelled => \sprintf('Course %s du %s annulée.', $ride->getReference(), $when),
            default => null,
        };
    }

    private function send(?string $phone, string $text, Ride $ride): bool
    {
        $number = PhoneNumber::toE164($phone);
        if (null === $number) {
            $this->logger->warning('SMS non envoyé : numéro invalide pour la course {ride}.', ['ride' => $ride->getReference()]);

            return false;
        }

        try {
            $this->texter->send(new SmsMessage($number, $text));

            return true;
        } catch (ExceptionInterface $e) {
            $this->logger->error('Échec d\'envoi d\'un SMS pour la course {ride} : {message}', ['ride' => $ride->getReference(), 'message' => $e->getMessage()]);

            return false;
        }
    }
}

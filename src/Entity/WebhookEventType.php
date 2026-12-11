<?php

declare(strict_types=1);

namespace App\Entity;

enum WebhookEventType: string
{
    case RideBooked = 'ride.booked';
    case RideAssigned = 'ride.assigned';
    case RideStarted = 'ride.started';
    case RideCompleted = 'ride.completed';
    case RideCancelled = 'ride.cancelled';
    case RideNoShow = 'ride.no_show';
    case InvoiceIssued = 'invoice.issued';
    case PaymentRecorded = 'payment.recorded';
    case Ping = 'ping';

    /**
     * @return list<self>
     */
    public static function subscribable(): array
    {
        $types = [];
        foreach (self::cases() as $type) {
            if (self::Ping !== $type) {
                $types[] = $type;
            }
        }

        return $types;
    }

    public function label(): string
    {
        return match ($this) {
            self::RideBooked => 'Course réservée',
            self::RideAssigned => 'Chauffeur affecté',
            self::RideStarted => 'Course démarrée',
            self::RideCompleted => 'Course terminée',
            self::RideCancelled => 'Course annulée',
            self::RideNoShow => 'Client absent',
            self::InvoiceIssued => 'Facture émise',
            self::PaymentRecorded => 'Paiement enregistré',
            self::Ping => 'Test',
        };
    }
}

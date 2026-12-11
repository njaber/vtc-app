<?php

declare(strict_types=1);

namespace App\Entity;

enum AuditCategory: string
{
    case Ride = 'ride';
    case Billing = 'billing';
    case Quote = 'quote';
    case Payroll = 'payroll';
    case Security = 'security';
    case Webhook = 'webhook';
    case Fleet = 'fleet';

    public static function ofAction(string $action): self
    {
        return match (explode('.', $action, 2)[0]) {
            'ride' => self::Ride,
            'quote' => self::Quote,
            'statement' => self::Payroll,
            'security' => self::Security,
            'webhook' => self::Webhook,
            'vehicle' => self::Fleet,
            default => self::Billing,
        };
    }

    /**
     * @return list<string>
     */
    public function prefixes(): array
    {
        return match ($this) {
            self::Ride => ['ride.'],
            self::Billing => ['invoice.', 'credit_note.', 'payment.', 'expense.', 'tip.'],
            self::Quote => ['quote.'],
            self::Payroll => ['statement.'],
            self::Security => ['security.'],
            self::Webhook => ['webhook.'],
            self::Fleet => ['vehicle.'],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Ride => 'Courses',
            self::Billing => 'Facturation',
            self::Quote => 'Devis',
            self::Payroll => 'Relevés',
            self::Security => 'Sécurité',
            self::Webhook => 'Webhooks',
            self::Fleet => 'Flotte',
        };
    }
}

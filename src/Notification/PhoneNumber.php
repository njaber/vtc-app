<?php

declare(strict_types=1);

namespace App\Notification;

final class PhoneNumber
{
    public static function toE164(?string $phone): ?string
    {
        if (null === $phone) {
            return null;
        }

        $digits = (string) preg_replace('/[^\d+]/', '', $phone);
        $digits = match (true) {
            str_starts_with($digits, '+') => $digits,
            str_starts_with($digits, '00') => '+'.substr($digits, 2),
            1 === preg_match('/^0[1-9]\d{8}$/', $digits) => '+33'.substr($digits, 1),
            default => '',
        };

        return 1 === preg_match('/^\+[1-9]\d{7,14}$/', $digits) ? $digits : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Webhook;

final class WebhookSignature
{
    private const string PREFIX = 'whsec_';

    public static function generateSecret(): string
    {
        return self::PREFIX.base64_encode(random_bytes(24));
    }

    public static function sign(string $secret, string $eventId, int $timestamp, string $body): string
    {
        $key = base64_decode(substr($secret, \strlen(self::PREFIX)), true);
        if (false === $key || !str_starts_with($secret, self::PREFIX)) {
            throw new \InvalidArgumentException('Secret de webhook invalide.');
        }

        return 'v1,'.base64_encode(hash_hmac('sha256', $eventId.'.'.$timestamp.'.'.$body, $key, true));
    }
}

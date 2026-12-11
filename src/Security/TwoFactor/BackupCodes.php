<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

final class BackupCodes
{
    public const int COUNT = 8;

    /**
     * @return list<string>
     */
    public static function generate(): array
    {
        $codes = [];
        for ($i = 0; $i < self::COUNT; ++$i) {
            $hex = bin2hex(random_bytes(4));
            $codes[] = substr($hex, 0, 4).'-'.substr($hex, 4);
        }

        return $codes;
    }

    /**
     * @param list<string> $codes
     *
     * @return list<string>
     */
    public static function hashAll(array $codes): array
    {
        return array_map(self::hash(...), $codes);
    }

    public static function hash(string $code): string
    {
        return hash('sha256', (string) preg_replace('/[^0-9a-f]/', '', mb_strtolower($code)));
    }
}

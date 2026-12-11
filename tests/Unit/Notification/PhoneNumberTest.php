<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification;

use App\Notification\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhoneNumberTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function numbers(): iterable
    {
        yield 'national avec espaces' => ['06 12 34 56 78', '+33612345678'];
        yield 'national avec points' => ['01.23.45.67.89', '+33123456789'];
        yield 'international' => ['+33 6 12 34 56 78', '+33612345678'];
        yield 'préfixe 00' => ['0044 20 7946 0958', '+442079460958'];
        yield 'trop court' => ['06 12 34', null];
        yield 'texte' => ['pas de numéro', null];
        yield 'vide' => [null, null];
    }

    #[DataProvider('numbers')]
    public function testNormalizesToE164(?string $input, ?string $expected): void
    {
        self::assertSame($expected, PhoneNumber::toE164($input));
    }
}

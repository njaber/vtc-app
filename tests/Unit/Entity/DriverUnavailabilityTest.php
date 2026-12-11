<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Driver;
use App\Entity\DriverUnavailability;
use PHPUnit\Framework\TestCase;

final class DriverUnavailabilityTest extends TestCase
{
    public function testOverlapIgnoresTouchingPeriods(): void
    {
        $absence = self::absence('2026-12-24 08:00', '2026-12-24 12:00');

        self::assertTrue($absence->overlaps(new \DateTimeImmutable('2026-12-24 11:00'), new \DateTimeImmutable('2026-12-24 13:00')));
        self::assertFalse($absence->overlaps(new \DateTimeImmutable('2026-12-24 12:00'), new \DateTimeImmutable('2026-12-24 13:30')));
        self::assertFalse($absence->overlaps(new \DateTimeImmutable('2026-12-24 06:30'), new \DateTimeImmutable('2026-12-24 08:00')));
    }

    public function testLabelPerDay(): void
    {
        $holidays = self::absence('2026-12-24 14:00', '2026-12-27 00:00');

        self::assertSame('14:00–24:00', $holidays->labelOn(new \DateTimeImmutable('2026-12-24')));
        self::assertSame('Journée', $holidays->labelOn(new \DateTimeImmutable('2026-12-26')));
        self::assertFalse($holidays->overlapsDay(new \DateTimeImmutable('2026-12-27')));
        self::assertSame('08:00–12:30', self::absence('2026-12-24 08:00', '2026-12-24 12:30')->labelOn(new \DateTimeImmutable('2026-12-24')));
    }

    public function testEndMustFollowStart(): void
    {
        $this->expectException(\DomainException::class);

        self::absence('2026-12-24 12:00', '2026-12-24 12:00');
    }

    public function testBlankReasonIsDropped(): void
    {
        self::assertNull(new DriverUnavailability(new Driver(), new \DateTimeImmutable('2026-12-24'), new \DateTimeImmutable('2026-12-25'), '  ', new \DateTimeImmutable())->getReason());
    }

    private static function absence(string $from, string $until): DriverUnavailability
    {
        return new DriverUnavailability(new Driver(), new \DateTimeImmutable($from), new \DateTimeImmutable($until), 'Congés', new \DateTimeImmutable('2026-12-01'));
    }
}

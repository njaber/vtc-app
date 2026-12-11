<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing;

use App\Pricing\CancellationPolicy;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class CancellationPolicyTest extends TestCase
{
    public function testLateCancellationIsChargedAShareOfThePrice(): void
    {
        $policy = new CancellationPolicy(24, 50, 100, 15);
        $ride = RideFactory::ride(4500, '2026-12-24 09:00');

        self::assertSame(0, $policy->lateCancellationFee($ride, new \DateTimeImmutable('2026-12-23 08:59'))->cents);
        self::assertSame(2250, $policy->lateCancellationFee($ride, new \DateTimeImmutable('2026-12-23 09:00'))->cents);
        self::assertSame(2250, $policy->lateCancellationFee($ride, new \DateTimeImmutable('2026-12-24 08:00'))->cents);
    }

    public function testNoShowIsDeclarableAfterTheGracePeriod(): void
    {
        $policy = new CancellationPolicy(24, 50, 100, 15);
        $ride = RideFactory::ride(4500, '2026-12-24 09:00');

        self::assertEquals(new \DateTimeImmutable('2026-12-24 09:15'), $policy->noShowDeclarableFrom($ride));
        self::assertSame(4500, $policy->noShowFee($ride)->cents);
    }

    public function testPercentagesAreBounded(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new CancellationPolicy(24, 120, 100, 15);
    }
}

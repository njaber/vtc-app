<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Rating\InvalidRating;
use App\Rating\RideRating;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class RideRatingTest extends TestCase
{
    public function testCompletedRideIsRatedOnce(): void
    {
        $ride = RideFactory::completedRide();
        self::assertTrue($ride->canBeRated());

        $ride->rate(new RideRating(4, '  Chauffeur ponctuel.  ', new \DateTimeImmutable('2026-12-25 10:00')));

        self::assertFalse($ride->canBeRated());
        self::assertSame(4, $ride->getRating()?->stars);
        self::assertSame('Chauffeur ponctuel.', $ride->getRating()->comment);

        $this->expectExceptionObject(InvalidRating::alreadyRated());
        $ride->rate(new RideRating(5, null, new \DateTimeImmutable('2026-12-26')));
    }

    public function testBlankCommentIsDropped(): void
    {
        $ride = RideFactory::completedRide();
        $ride->rate(new RideRating(5, '   ', new \DateTimeImmutable('2026-12-25')));

        self::assertNull($ride->getRating()?->comment);
    }

    public function testRideMustBeCompleted(): void
    {
        $this->expectExceptionObject(InvalidRating::notCompleted());

        RideFactory::ride()->rate(new RideRating(5, null, new \DateTimeImmutable('2026-12-25')));
    }

    public function testStarsAreBetweenOneAndFive(): void
    {
        $this->expectExceptionObject(InvalidRating::outOfRange());

        new RideRating(6, null, new \DateTimeImmutable());
    }

    public function testRatingIsRequestedTheDayAfterAndOnlyOnce(): void
    {
        $ride = RideFactory::completedRide();

        self::assertFalse($ride->needsRatingRequest(new \DateTimeImmutable('2026-12-24 18:00')));
        self::assertTrue($ride->needsRatingRequest(new \DateTimeImmutable('2026-12-25 09:00')));
        self::assertFalse($ride->needsRatingRequest(new \DateTimeImmutable('2027-01-05')));

        $ride->markRatingRequested(new \DateTimeImmutable('2026-12-25 09:00'));
        self::assertFalse($ride->needsRatingRequest(new \DateTimeImmutable('2026-12-25 10:00')));
    }
}

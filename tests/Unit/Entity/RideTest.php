<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Booking\InvalidRideTransition;
use App\Booking\RideMarkingStore;
use App\Entity\RideStatus;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;

final class RideTest extends TestCase
{
    public function testNewRideIsBooked(): void
    {
        $ride = RideFactory::ride();

        self::assertSame(RideStatus::Booked, $ride->getStatus());
        self::assertNull($ride->getDriver());
        self::assertSame(8.5, $ride->getDistanceKm());
        self::assertSame('C-000042', $ride->getReference());
    }

    public function testFullLifecycle(): void
    {
        $ride = RideFactory::ride();
        $driver = RideFactory::driver();
        $stateMachine = RideFactory::stateMachine();

        $stateMachine->apply($ride, 'assign', [RideMarkingStore::DRIVER => $driver]);
        self::assertSame(RideStatus::Assigned, $ride->getStatus());
        self::assertSame($driver, $ride->getDriver());

        $stateMachine->apply($ride, 'start', [RideMarkingStore::AT => new \DateTimeImmutable('2026-12-24 09:05')]);
        self::assertSame(RideStatus::InProgress, $ride->getStatus());

        $stateMachine->apply($ride, 'complete', [RideMarkingStore::AT => new \DateTimeImmutable('2026-12-24 09:30')]);
        self::assertSame(RideStatus::Completed, $ride->getStatus());
        self::assertEquals(new \DateTimeImmutable('2026-12-24 09:30'), $ride->getCompletedAt());
    }

    public function testDriverCanBeReplacedBeforeStart(): void
    {
        $ride = RideFactory::ride();
        $stateMachine = RideFactory::stateMachine();
        $stateMachine->apply($ride, 'assign', [RideMarkingStore::DRIVER => RideFactory::driver()]);
        $other = RideFactory::driver();

        $stateMachine->apply($ride, 'assign', [RideMarkingStore::DRIVER => $other]);

        self::assertSame($other, $ride->getDriver());
    }

    /**
     * @return iterable<string, array{RideStatus, list<string>}>
     */
    public static function enabledTransitions(): iterable
    {
        yield 'réservée' => [RideStatus::Booked, ['assign', 'cancel']];
        yield 'affectée' => [RideStatus::Assigned, ['assign', 'start', 'cancel', 'no_show']];
        yield 'en cours' => [RideStatus::InProgress, ['complete']];
        yield 'terminée' => [RideStatus::Completed, []];
        yield 'annulée' => [RideStatus::Cancelled, []];
        yield 'client absent' => [RideStatus::NoShow, []];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('enabledTransitions')]
    public function testEnabledTransitions(RideStatus $status, array $expected): void
    {
        $ride = RideFactory::ride();
        new \ReflectionProperty($ride, 'status')->setValue($ride, $status);

        $enabled = array_map(static fn ($transition) => $transition->getName(), RideFactory::stateMachine()->getEnabledTransitions($ride));

        self::assertEqualsCanonicalizing($expected, $enabled);
    }

    public function testCannotStartWithoutDriver(): void
    {
        $this->expectException(NotEnabledTransitionException::class);

        RideFactory::stateMachine()->apply(RideFactory::ride(), 'start', [RideMarkingStore::AT => new \DateTimeImmutable()]);
    }

    public function testCannotAssignInactiveDriver(): void
    {
        $this->expectException(InvalidRideTransition::class);

        RideFactory::ride()->assign(RideFactory::driver(active: false));
    }
}

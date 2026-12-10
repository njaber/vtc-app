<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Booking\RideMarkingStore;
use App\Entity\Ride;
use App\Entity\User;
use App\Security\RideVoter;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class RideVoterTest extends TestCase
{
    private Ride $ride;
    private User $driverUser;
    private User $customerUser;

    protected function setUp(): void
    {
        $this->ride = RideFactory::ride();
        $driver = RideFactory::driver();
        $driver->setEmail('driver@example.com');
        RideFactory::stateMachine()->apply($this->ride, 'assign', [RideMarkingStore::DRIVER => $driver]);

        $this->driverUser = User::forDriver($driver);
        $this->customerUser = User::forCustomer($this->ride->getCustomer());
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function permissions(): iterable
    {
        yield 'driver views' => ['driver', RideVoter::VIEW, VoterInterface::ACCESS_GRANTED];
        yield 'driver drives' => ['driver', RideVoter::DRIVE, VoterInterface::ACCESS_GRANTED];
        yield 'driver cannot cancel' => ['driver', RideVoter::CANCEL, VoterInterface::ACCESS_DENIED];
        yield 'customer views' => ['customer', RideVoter::VIEW, VoterInterface::ACCESS_GRANTED];
        yield 'customer cannot drive' => ['customer', RideVoter::DRIVE, VoterInterface::ACCESS_DENIED];
        yield 'customer cancels in time' => ['customer', RideVoter::CANCEL, VoterInterface::ACCESS_GRANTED];
        yield 'stranger sees nothing' => ['stranger', RideVoter::VIEW, VoterInterface::ACCESS_DENIED];
    }

    #[DataProvider('permissions')]
    public function testPermissions(string $who, string $attribute, int $expected): void
    {
        $user = match ($who) {
            'driver' => $this->driverUser,
            'customer' => $this->customerUser,
            default => User::forCustomer(RideFactory::customer()),
        };

        self::assertSame($expected, $this->vote($user, $attribute, '2026-12-23 12:00'));
    }

    public function testCustomerCannotCancelLessThanOneHourBeforePickup(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->customerUser, RideVoter::CANCEL, '2026-12-24 08:30'));
    }

    public function testUnsupportedAttributeAbstains(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->customerUser, 'SOMETHING_ELSE', '2026-12-23 12:00'));
    }

    private function vote(User $user, string $attribute, string $now): int
    {
        $voter = new RideVoter(new MockClock($now), RideFactory::stateMachine());
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());

        return $voter->vote($token, $this->ride, [$attribute]);
    }
}

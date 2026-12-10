<?php

declare(strict_types=1);

namespace App\Security;

use App\Booking\RideTransition;
use App\Entity\Ride;
use App\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * @extends Voter<string, Ride>
 */
final class RideVoter extends Voter
{
    public const string VIEW = 'RIDE_VIEW';
    public const string DRIVE = 'RIDE_DRIVE';
    public const string CANCEL = 'RIDE_CANCEL';
    public const string RATE = 'RIDE_RATE';

    private const string CUSTOMER_CANCELLATION_NOTICE = '+1 hour';

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly WorkflowInterface $rideStateMachine,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::DRIVE, self::CANCEL, self::RATE], true) && $subject instanceof Ride;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $isDriver = null !== $user->getDriver() && $subject->getDriver() === $user->getDriver();
        $isCustomer = null !== $user->getCustomer() && $subject->getCustomer() === $user->getCustomer();

        return match ($attribute) {
            self::VIEW => $isDriver || $isCustomer || \in_array('ROLE_ADMIN', $user->getRoles(), true),
            self::DRIVE => $isDriver,
            self::CANCEL => $isCustomer && $this->customerCanStillCancel($subject, $vote),
            self::RATE => $isCustomer && $subject->canBeRated(),
            default => false,
        };
    }

    private function customerCanStillCancel(Ride $ride, ?Vote $vote): bool
    {
        if (!$this->rideStateMachine->can($ride, RideTransition::Cancel->value)) {
            $vote?->addReason('La course ne peut plus être annulée.');

            return false;
        }

        if ($ride->getPickupAt() <= $this->clock->now()->modify(self::CUSTOMER_CANCELLATION_NOTICE)) {
            $vote?->addReason('Annulation possible jusqu\'à une heure avant la prise en charge.');

            return false;
        }

        return true;
    }
}

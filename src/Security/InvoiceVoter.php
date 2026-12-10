<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Invoice;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, Invoice>
 */
final class InvoiceVoter extends Voter
{
    public const string VIEW = 'INVOICE_VIEW';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof Invoice;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        $customer = $user instanceof User ? $user->getCustomer() : null;
        if (null === $customer) {
            return false;
        }

        return $subject->getCustomer() === $customer
            || (null !== $subject->getBusinessAccount() && $subject->getBusinessAccount() === $customer->getBusinessAccount());
    }
}

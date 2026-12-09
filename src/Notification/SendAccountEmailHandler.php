<?php

declare(strict_types=1);

namespace App\Notification;

use App\Notification\Message\AccountEmailType;
use App\Notification\Message\SendAccountEmail;
use App\Repository\UserRepository;
use App\Security\SignedAccountLinks;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendAccountEmailHandler
{
    public function __construct(
        private UserRepository $users,
        private SignedAccountLinks $links,
        private Mailer $mailer,
    ) {
    }

    public function __invoke(SendAccountEmail $message): void
    {
        $user = $this->users->find($message->userId);

        if (null === $user) {
            return;
        }

        match ($message->type) {
            AccountEmailType::PasswordReset => $this->mailer->sendPasswordReset($user, $this->links->passwordResetUrl($user)),
            AccountEmailType::EmailVerification => $user->isEmailVerified()
                ? null
                : $this->mailer->sendEmailVerification($user, $this->links->emailVerificationUrl($user)),
        };
    }
}

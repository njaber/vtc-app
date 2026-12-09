<?php

declare(strict_types=1);

namespace App\Notification\Message;

enum AccountEmailType: string
{
    case PasswordReset = 'password_reset';
    case EmailVerification = 'email_verification';
}

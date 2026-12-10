<?php

declare(strict_types=1);

namespace App\Notification\Message;

enum RideNotificationType: string
{
    case Booked = 'booked';
    case Assigned = 'assigned';
    case Cancelled = 'cancelled';
    case Reminder = 'reminder';
    case RatingRequest = 'rating_request';
}

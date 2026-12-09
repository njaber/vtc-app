<?php

declare(strict_types=1);

namespace App\Notification\Message;

final readonly class SendRideNotification implements AsyncMessage
{
    public function __construct(
        public int $rideId,
        public RideNotificationType $type,
    ) {
    }
}

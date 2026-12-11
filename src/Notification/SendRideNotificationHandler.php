<?php

declare(strict_types=1);

namespace App\Notification;

use App\Notification\Message\SendRideNotification;
use App\Repository\RideRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendRideNotificationHandler
{
    public function __construct(
        private RideRepository $rides,
        private Mailer $mailer,
        private SmsSender $sms,
    ) {
    }

    public function __invoke(SendRideNotification $message): void
    {
        $ride = $this->rides->find($message->rideId);

        if (null !== $ride) {
            $this->mailer->sendRideNotification($ride, $message->type);
            $this->sms->sendRideNotification($ride, $message->type);
        }
    }
}

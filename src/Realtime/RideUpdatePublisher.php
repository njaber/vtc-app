<?php

declare(strict_types=1);

namespace App\Realtime;

use App\Booking\Event\RideAssigned;
use App\Booking\Event\RideBooked;
use App\Booking\Event\RideCancelled;
use App\Booking\Event\RideCompleted;
use App\Booking\Event\RideMarkedNoShow;
use App\Booking\Event\RideStarted;
use App\Rating\Event\RideRated;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Contracts\Service\ResetInterface;

final class RideUpdatePublisher implements ResetInterface
{
    public const string REFRESH = '<turbo-stream action="refresh"></turbo-stream>';

    /** @var array<string, true> */
    private array $pendingTopics = [];

    public function __construct(
        private readonly HubInterface $hub,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[AsEventListener(RideBooked::class)]
    #[AsEventListener(RideAssigned::class)]
    #[AsEventListener(RideStarted::class)]
    #[AsEventListener(RideCompleted::class)]
    #[AsEventListener(RideCancelled::class)]
    #[AsEventListener(RideMarkedNoShow::class)]
    #[AsEventListener(RideRated::class)]
    public function onRideChanged(RideBooked|RideAssigned|RideStarted|RideCompleted|RideCancelled|RideMarkedNoShow|RideRated $event): void
    {
        foreach (RideTopics::concerning($event->ride) as $topic) {
            $this->pendingTopics[$topic] = true;
        }
    }

    #[AsEventListener(KernelEvents::TERMINATE)]
    #[AsEventListener(ConsoleEvents::TERMINATE)]
    #[AsEventListener(WorkerMessageHandledEvent::class)]
    public function publish(): void
    {
        if ([] === $this->pendingTopics) {
            return;
        }

        $topics = array_keys($this->pendingTopics);
        $this->pendingTopics = [];

        foreach ($topics as $topic) {
            try {
                $this->hub->publish(new Update($topic, self::REFRESH, private: true));
            } catch (\Throwable $e) {
                $this->logger->warning('Mise à jour temps réel non publiée : {message}', ['message' => $e->getMessage(), 'topic' => $topic]);

                return;
            }
        }
    }

    public function reset(): void
    {
        $this->pendingTopics = [];
    }
}

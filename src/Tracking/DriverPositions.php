<?php

declare(strict_types=1);

namespace App\Tracking;

use App\Booking\Event\RideCancelled;
use App\Booking\Event\RideCompleted;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Realtime\RideTopics;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

final readonly class DriverPositions
{
    public function __construct(
        #[Target('tracking.cache')]
        private CacheItemPoolInterface $cache,
        private HubInterface $hub,
        private Environment $twig,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function record(Ride $ride, PositionReport $report): DriverPosition
    {
        if (RideStatus::InProgress !== $ride->getStatus()) {
            throw new \DomainException('La position ne se partage que pendant la course.');
        }

        $position = new DriverPosition($report->latitude, $report->longitude, $report->accuracy, $this->clock->now());
        $this->cache->save($this->cache->getItem(self::key($ride))->set($position));
        $this->publish($ride, $position);

        return $position;
    }

    #[AsTwigFunction('driver_position')]
    public function latest(Ride $ride): ?DriverPosition
    {
        if (RideStatus::InProgress !== $ride->getStatus()) {
            return null;
        }

        $position = $this->cache->getItem(self::key($ride))->get();

        return $position instanceof DriverPosition ? $position : null;
    }

    #[AsEventListener(RideCompleted::class)]
    #[AsEventListener(RideCancelled::class)]
    public function forget(RideCompleted|RideCancelled $event): void
    {
        $this->cache->deleteItem(self::key($event->ride));
    }

    private function publish(Ride $ride, DriverPosition $position): void
    {
        $stream = $this->twig->render('tracking/position.stream.html.twig', ['ride' => $ride, 'position' => $position]);

        foreach ([RideTopics::ALL, RideTopics::customer($ride->getCustomer())] as $topic) {
            try {
                $this->hub->publish(new Update($topic, $stream, private: true));
            } catch (\Throwable $e) {
                $this->logger->warning('Position du chauffeur non publiée : {message}', ['message' => $e->getMessage(), 'topic' => $topic]);

                return;
            }
        }
    }

    private static function key(Ride $ride): string
    {
        return 'ride_position_'.$ride->getId();
    }
}

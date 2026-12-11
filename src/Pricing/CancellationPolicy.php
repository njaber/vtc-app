<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Entity\Ride;
use App\Shared\Money;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

final readonly class CancellationPolicy
{
    public function __construct(
        #[Autowire(env: 'int:APP_LATE_CANCELLATION_HOURS')]
        private int $lateCancellationHours,
        #[Autowire(env: 'int:APP_LATE_CANCELLATION_FEE')]
        private int $lateCancellationPercent,
        #[Autowire(env: 'int:APP_NO_SHOW_FEE')]
        private int $noShowPercent,
        #[Autowire(env: 'int:APP_NO_SHOW_DELAY_MINUTES')]
        private int $noShowDelayMinutes,
    ) {
        foreach ([$lateCancellationPercent, $noShowPercent] as $percent) {
            if ($percent < 0 || $percent > 100) {
                throw new \InvalidArgumentException('Un pourcentage de frais doit être compris entre 0 et 100.');
            }
        }
    }

    public function isLate(Ride $ride, \DateTimeImmutable $now): bool
    {
        return $ride->getPickupAt() <= $now->modify(\sprintf('+%d hours', $this->lateCancellationHours));
    }

    public function lateCancellationFee(Ride $ride, \DateTimeImmutable $now): Money
    {
        return $this->isLate($ride, $now) ? self::share($ride, $this->lateCancellationPercent) : Money::zero();
    }

    public function noShowFee(Ride $ride): Money
    {
        return self::share($ride, $this->noShowPercent);
    }

    public function noShowDeclarableFrom(Ride $ride): \DateTimeImmutable
    {
        return $ride->getPickupAt()->modify(\sprintf('+%d minutes', $this->noShowDelayMinutes));
    }

    #[AsTwigFunction('late_cancellation_hours')]
    public function lateCancellationHours(): int
    {
        return $this->lateCancellationHours;
    }

    public function lateCancellationPercent(): int
    {
        return $this->lateCancellationPercent;
    }

    private static function share(Ride $ride, int $percent): Money
    {
        return Money::fromCents((int) round($ride->getPrice()->cents * $percent / 100));
    }
}

<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Shared\Money;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class WaitingCharges
{
    public const int MAX_MINUTES = 240;

    public function __construct(
        #[Autowire(env: 'float:APP_WAITING_PRICE_PER_MINUTE')]
        private float $pricePerMinute,
        #[Autowire(env: 'int:APP_WAITING_FREE_MINUTES')]
        private int $freeMinutes,
    ) {
    }

    public function for(int $minutes): ?WaitingTime
    {
        if ($minutes < 0 || $minutes > self::MAX_MINUTES) {
            throw new \InvalidArgumentException(\sprintf('Le temps d\'attente doit être compris entre 0 et %d minutes.', self::MAX_MINUTES));
        }
        if (0 === $minutes) {
            return null;
        }

        $billed = max(0, $minutes - $this->freeMinutes);

        return new WaitingTime($minutes, $billed, Money::euros($this->pricePerMinute)->multiply($billed));
    }

    public function freeMinutes(): int
    {
        return $this->freeMinutes;
    }
}

<?php

declare(strict_types=1);

namespace App\Promotion;

use App\Booking\Event\RideCancelled;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final readonly class ReleasePromoCodeWhenRideCancelled
{
    public function __construct(
        private PromoCodes $promoCodes,
    ) {
    }

    #[AsEventListener]
    public function __invoke(RideCancelled $event): void
    {
        $promoCode = $event->ride->getPromoCode();
        if (null !== $promoCode) {
            $this->promoCodes->release($promoCode);
        }
    }
}

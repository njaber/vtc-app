<?php

declare(strict_types=1);

namespace App\Promotion;

use App\Entity\PromoCode;
use App\Repository\PromoCodeRepository;
use Psr\Clock\ClockInterface;

final readonly class PromoCodes
{
    public function __construct(
        private PromoCodeRepository $repository,
        private ClockInterface $clock,
    ) {
    }

    public function findUsable(?string $code): ?PromoCode
    {
        if (null === $code || '' === trim($code)) {
            return null;
        }

        $promoCode = $this->repository->findOneByCode($code);

        return null !== $promoCode && $promoCode->isUsableAt($this->clock->now()) ? $promoCode : null;
    }

    public function redeem(string $code): PromoCode
    {
        $promoCode = $this->findUsable($code) ?? throw InvalidPromoCode::unusable(PromoCode::normalize($code));

        if (!$this->repository->tryIncrementUses($promoCode)) {
            throw InvalidPromoCode::exhausted((string) $promoCode->getCode());
        }

        return $promoCode;
    }

    public function release(PromoCode $promoCode): void
    {
        $this->repository->decrementUses($promoCode);
    }
}

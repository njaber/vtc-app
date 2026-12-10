<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Entity\Ride;
use App\Shared\Money;

final readonly class DriverEarnings
{
    /**
     * @param list<EarningsLine> $lines
     */
    private function __construct(
        public array $lines,
        public int $commissionRate,
        public Money $gross,
        public Money $net,
        public Money $commission,
        public Money $earnings,
    ) {
    }

    /**
     * @param iterable<Ride> $rides
     */
    public static function of(iterable $rides, int $commissionRate, int $vatRate): self
    {
        if ($commissionRate < 0 || $commissionRate > 100) {
            throw new \InvalidArgumentException('Taux de commission invalide.');
        }

        $lines = [];
        $gross = $net = $commission = $earnings = Money::zero();

        foreach ($rides as $ride) {
            $completedAt = $ride->getCompletedAt() ?? throw new \DomainException(\sprintf('La course %s n\'est pas terminée.', $ride->getReference()));
            $lineGross = $ride->getPrice();
            $lineNet = $lineGross->excludingVat($vatRate);
            $lineCommission = Money::fromCents((int) round($lineNet->cents * $commissionRate / 100));
            $lineEarnings = $lineNet->subtract($lineCommission);

            $lines[] = new EarningsLine(
                $ride->getReference(),
                $completedAt,
                $ride->getPickupAddress().' → '.$ride->getDropoffAddress(),
                $lineGross,
                $lineNet,
                $lineCommission,
                $lineEarnings,
            );
            $gross = $gross->add($lineGross);
            $net = $net->add($lineNet);
            $commission = $commission->add($lineCommission);
            $earnings = $earnings->add($lineEarnings);
        }

        return new self($lines, $commissionRate, $gross, $net, $commission, $earnings);
    }

    public function rideCount(): int
    {
        return \count($this->lines);
    }
}

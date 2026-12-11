<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Entity\Ride;
use App\Entity\Tip;
use App\Shared\Money;

final readonly class DriverEarnings
{
    /**
     * @param list<EarningsLine> $lines
     * @param list<TipLine>      $tips
     */
    private function __construct(
        public array $lines,
        public array $tips,
        public int $commissionRate,
        public Money $gross,
        public Money $net,
        public Money $commission,
        public Money $earnings,
        public Money $expenses,
        public Money $tipsTotal,
    ) {
    }

    /**
     * @param iterable<Ride> $rides
     * @param iterable<Tip>  $tips
     */
    public static function of(iterable $rides, int $commissionRate, int $vatRate, iterable $tips = []): self
    {
        if ($commissionRate < 0 || $commissionRate > 100) {
            throw new \InvalidArgumentException('Taux de commission invalide.');
        }

        $lines = [];
        $gross = $net = $commission = $earnings = $expenses = Money::zero();

        foreach ($rides as $ride) {
            if (!$ride->isBillable()) {
                throw new \DomainException(\sprintf('La course %s n\'est pas terminée.', $ride->getReference()));
            }
            $endedAt = $ride->getEndedAt() ?? throw new \LogicException('Date de fin manquante.');
            $lineGross = $ride->getBillableAmount();
            $lineNet = $lineGross->excludingVat($vatRate);
            $lineCommission = Money::fromCents((int) round($lineNet->cents * $commissionRate / 100));
            $lineEarnings = $lineNet->subtract($lineCommission);
            $lineExpenses = $ride->getApprovedExpensesTotal();
            $route = $ride->getPickupAddress().' → '.$ride->getDropoffAddress();

            $lines[] = new EarningsLine(
                $ride->getReference(),
                $endedAt,
                $ride->isChargedWithoutService() ? $ride->getFeeLabel().' : '.$route : $route,
                $lineGross,
                $lineNet,
                $lineCommission,
                $lineEarnings,
                $lineExpenses,
            );
            $gross = $gross->add($lineGross);
            $net = $net->add($lineNet);
            $commission = $commission->add($lineCommission);
            $earnings = $earnings->add($lineEarnings);
            $expenses = $expenses->add($lineExpenses);
        }

        $tipLines = [];
        $tipsTotal = Money::zero();
        foreach ($tips as $tip) {
            $tipLines[] = new TipLine($tip->getRide()->getReference(), $tip->getPaidAt(), $tip->getAmount());
            $tipsTotal = $tipsTotal->add($tip->getAmount());
        }

        return new self($lines, $tipLines, $commissionRate, $gross, $net, $commission, $earnings, $expenses, $tipsTotal);
    }

    public function rideCount(): int
    {
        return \count($this->lines);
    }

    public function isEmpty(): bool
    {
        return [] === $this->lines && [] === $this->tips;
    }

    public function totalDue(): Money
    {
        return $this->earnings->add($this->expenses)->add($this->tipsTotal);
    }
}

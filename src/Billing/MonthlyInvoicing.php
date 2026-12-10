<?php

declare(strict_types=1);

namespace App\Billing;

use App\Entity\BusinessAccount;
use App\Entity\Invoice;
use App\Entity\Ride;
use App\Repository\RideRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class MonthlyInvoicing
{
    private const array MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(
        private RideRepository $rides,
        private InvoiceIssuer $issuer,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<Invoice>
     */
    public function issueForPastMonths(): array
    {
        return $this->issue($this->clock->now()->modify('first day of this month')->setTime(0, 0));
    }

    /**
     * @return list<Invoice>
     */
    public function issueNow(BusinessAccount $account): array
    {
        return $this->issue(null, $account);
    }

    /**
     * @return list<Invoice>
     */
    private function issue(?\DateTimeImmutable $completedBefore, ?BusinessAccount $onlyFor = null): array
    {
        return $this->entityManager->wrapInTransaction(function () use ($completedBefore, $onlyFor): array {
            $byAccount = [];
            foreach ($this->rides->findUninvoicedBusinessRides($completedBefore, $onlyFor) as $ride) {
                $account = $ride->getCustomer()->getBusinessAccount();
                if (null !== $account) {
                    $byAccount[(int) $account->getId()][] = $ride;
                }
            }

            $invoices = [];
            foreach ($byAccount as $rides) {
                $account = $rides[0]->getCustomer()->getBusinessAccount() ?? throw new \LogicException('Compte entreprise manquant.');
                $invoices[] = $this->issuer->issueForBusinessAccount($account, $rides, self::period($rides));
            }

            return $invoices;
        });
    }

    /**
     * @param non-empty-list<Ride> $rides
     */
    private static function period(array $rides): string
    {
        $months = [];
        foreach ($rides as $ride) {
            $completedAt = $ride->getCompletedAt() ?? $ride->getPickupAt();
            $months[$completedAt->format('Y-m')] = self::MONTHS[(int) $completedAt->format('n') - 1].' '.$completedAt->format('Y');
        }
        ksort($months);

        return 1 === \count($months) ? (string) reset($months) : \sprintf('%s à %s', reset($months), end($months));
    }
}

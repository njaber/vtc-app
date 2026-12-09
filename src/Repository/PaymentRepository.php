<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Payment;
use App\Entity\PaymentMethod;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Payment>
 */
class PaymentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Payment::class);
    }

    public function collectedCentsBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COALESCE(SUM(p.amountCents), 0)')
            ->andWhere('p.paidAt >= :from AND p.paidAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return array<string, int> collected cents by month (Y-m)
     */
    public function monthlyCollectedCents(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllKeyValue(
            "SELECT to_char(date_trunc('month', paid_at), 'YYYY-MM'), SUM(amount_cents)
             FROM payment WHERE paid_at >= :from AND paid_at < :to GROUP BY 1",
            ['from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s')],
        );

        $cents = [];
        foreach ($rows as $month => $total) {
            $cents[(string) $month] = is_numeric($total) ? (int) $total : 0;
        }

        return $cents;
    }

    /**
     * @return iterable<array{paidAt: \DateTimeImmutable, amountCents: int, method: PaymentMethod, reference: ?string, number: string, billedName: string}>
     */
    public function iterateBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): iterable
    {
        return $this->createQueryBuilder('p')
            ->select('p.paidAt', 'p.amountCents', 'p.method', 'p.reference', 'i.number', 'i.billedName')
            ->join('p.invoice', 'i')
            ->andWhere('p.paidAt >= :from AND p.paidAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('p.paidAt', \SortDirection::Ascending)
            ->addOrderBy('p.id', \SortDirection::Ascending)
            ->getQuery()
            ->toIterable();
    }
}

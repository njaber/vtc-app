<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\Invoice;
use App\Entity\InvoicePaymentStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Invoice>
 */
class InvoiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invoice::class);
    }

    /**
     * @return list<Invoice>
     */
    public function findByPaymentStatus(?InvoicePaymentStatus $status): array
    {
        $qb = $this->createQueryBuilder('i')
            ->orderBy('i.issuedAt', 'DESC')
            ->addOrderBy('i.id', 'DESC');

        match ($status) {
            InvoicePaymentStatus::Unpaid => $qb->andWhere('i.paidCents = 0'),
            InvoicePaymentStatus::PartiallyPaid => $qb->andWhere('i.paidCents > 0 AND i.paidCents < i.totalCents'),
            InvoicePaymentStatus::Paid => $qb->andWhere('i.paidCents = i.totalCents'),
            null => null,
        };

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<Invoice>
     */
    public function findForCustomer(Customer $customer): array
    {
        return $this->createQueryBuilder('i')
            ->addSelect('r')
            ->join('i.ride', 'r')
            ->andWhere('r.customer = :customer')
            ->setParameter('customer', $customer)
            ->orderBy('i.issuedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function outstandingCents(): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COALESCE(SUM(i.totalCents - i.paidCents), 0)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function lastNumberForYear(int $year): ?string
    {
        $number = $this->createQueryBuilder('i')
            ->select('MAX(i.number)')
            ->andWhere('i.number LIKE :prefix')
            ->setParameter('prefix', \sprintf('F-%d-%%', $year))
            ->getQuery()
            ->getSingleScalarResult();

        return \is_string($number) ? $number : null;
    }

    /**
     * @return array<string, int> invoiced cents by month (Y-m)
     */
    public function monthlyRevenueCents(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllKeyValue(
            "SELECT to_char(date_trunc('month', issued_at), 'YYYY-MM'), SUM(total_cents)
             FROM invoice WHERE issued_at >= :from AND issued_at < :to GROUP BY 1",
            ['from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s')],
        );

        $cents = [];
        foreach ($rows as $month => $total) {
            $cents[(string) $month] = is_numeric($total) ? (int) $total : 0;
        }

        return $cents;
    }

    public function revenueCentsBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COALESCE(SUM(i.totalCents), 0)')
            ->andWhere('i.issuedAt >= :from AND i.issuedAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getSingleScalarResult();
    }
}

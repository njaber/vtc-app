<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Invoice;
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
    public function findLatestFirst(): array
    {
        return $this->findBy([], ['issuedAt' => 'DESC', 'id' => 'DESC']);
    }

    public function lastNumberForYear(int $year): ?string
    {
        return $this->createQueryBuilder('i')
            ->select('MAX(i.number)')
            ->andWhere('i.number LIKE :prefix')
            ->setParameter('prefix', \sprintf('F-%d-%%', $year))
            ->getQuery()
            ->getSingleScalarResult();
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

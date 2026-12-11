<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CreditNote;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CreditNote>
 */
class CreditNoteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CreditNote::class);
    }

    public function lastNumberForYear(int $year): ?string
    {
        $number = $this->createQueryBuilder('c')
            ->select('MAX(c.number)')
            ->andWhere('c.number LIKE :prefix')
            ->setParameter('prefix', \sprintf('A-%d-%%', $year))
            ->getQuery()
            ->getSingleScalarResult();

        return \is_string($number) ? $number : null;
    }

    /**
     * @return iterable<array{number: string, issuedAt: \DateTimeImmutable, billedName: string, billedCompany: ?string, billedEmail: string, description: string, totalCents: int, disbursementCents: int, vatRate: int, invoiceNumber: string}>
     */
    public function iterateIssuedBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): iterable
    {
        return $this->createQueryBuilder('c')
            ->select('c.number', 'c.issuedAt', 'c.billedName', 'c.billedCompany', 'c.billedEmail', 'c.description', 'c.totalCents', 'c.disbursementCents', 'c.vatRate', 'i.number AS invoiceNumber')
            ->join('c.invoice', 'i')
            ->andWhere('c.issuedAt >= :from AND c.issuedAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('c.number', \SortDirection::Ascending)
            ->getQuery()
            ->toIterable();
    }
}

<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Quote;
use App\Entity\QuoteStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Quote>
 */
class QuoteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Quote::class);
    }

    public function lastNumberForYear(int $year): ?string
    {
        $number = $this->createQueryBuilder('q')
            ->select('MAX(q.number)')
            ->andWhere('q.number LIKE :prefix')
            ->setParameter('prefix', \sprintf('D-%d-%%', $year))
            ->getQuery()
            ->getSingleScalarResult();

        return \is_string($number) ? $number : null;
    }

    /**
     * @return list<Quote>
     */
    public function findLatest(?QuoteStatus $status = null, int $limit = 200): array
    {
        $qb = $this->createQueryBuilder('q')
            ->orderBy('q.issuedAt', \SortDirection::Descending)
            ->setMaxResults($limit);
        if (null !== $status) {
            $qb->andWhere('q.status = :status')->setParameter('status', $status);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<Quote>
     */
    public function findSentValidBefore(\DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('q')
            ->andWhere('q.status = :sent')
            ->andWhere('q.validUntil < :now')
            ->setParameter('sent', QuoteStatus::Sent)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();
    }
}

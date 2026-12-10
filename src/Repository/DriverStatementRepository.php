<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Driver;
use App\Entity\DriverStatement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DriverStatement>
 */
class DriverStatementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DriverStatement::class);
    }

    public function lastNumberForYear(int $year): ?string
    {
        $number = $this->createQueryBuilder('s')
            ->select('MAX(s.number)')
            ->andWhere('s.number LIKE :prefix')
            ->setParameter('prefix', \sprintf('R-%d-%%', $year))
            ->getQuery()
            ->getSingleScalarResult();

        return \is_string($number) ? $number : null;
    }

    public function existsFor(Driver $driver, \DateTimeImmutable $month): bool
    {
        return null !== $this->findOneBy(['driver' => $driver, 'month' => $month]);
    }

    /**
     * @return list<DriverStatement>
     */
    public function findLatest(int $limit = 100): array
    {
        return $this->createQueryBuilder('s')
            ->orderBy('s.month', \SortDirection::Descending)
            ->addOrderBy('s.driverName')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<DriverStatement>
     */
    public function findForDriver(Driver $driver): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.driver = :driver')
            ->setParameter('driver', $driver)
            ->orderBy('s.month', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return iterable<DriverStatement>
     */
    public function iterateForMonthsBetween(\DateTimeImmutable $from, \DateTimeImmutable $until): iterable
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.month >= :from')
            ->andWhere('s.month < :until')
            ->setParameter('from', $from)
            ->setParameter('until', $until)
            ->orderBy('s.month')
            ->addOrderBy('s.driverName')
            ->getQuery()
            ->toIterable();
    }
}

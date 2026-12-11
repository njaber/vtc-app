<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Driver;
use App\Entity\DriverUnavailability;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DriverUnavailability>
 */
class DriverUnavailabilityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DriverUnavailability::class);
    }

    public function hasOverlap(Driver $driver, \DateTimeImmutable $from, \DateTimeImmutable $until): bool
    {
        return [] !== $this->findForDriversBetween([$driver], $from, $until);
    }

    /**
     * @param list<Driver> $drivers
     *
     * @return list<DriverUnavailability>
     */
    public function findForDriversBetween(array $drivers, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        if ([] === $drivers) {
            return [];
        }

        return $this->createQueryBuilder('u')
            ->andWhere('u.driver IN (:drivers)')
            ->andWhere('u.startsAt < :until')
            ->andWhere('u.endsAt > :from')
            ->setParameter('drivers', $drivers)
            ->setParameter('from', $from)
            ->setParameter('until', $until)
            ->orderBy('u.startsAt')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<DriverUnavailability>
     */
    public function findCurrentAndUpcoming(Driver $driver, \DateTimeImmutable $now): array
    {
        return $this->createQueryBuilder('u')
            ->andWhere('u.driver = :driver')
            ->andWhere('u.endsAt > :now')
            ->setParameter('driver', $driver)
            ->setParameter('now', $now)
            ->orderBy('u.startsAt')
            ->getQuery()
            ->getResult();
    }
}

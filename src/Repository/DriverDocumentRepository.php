<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\DriverDocument;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DriverDocument>
 */
class DriverDocumentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DriverDocument::class);
    }

    /**
     * @return list<DriverDocument>
     */
    public function findExpiringWithoutAlert(\DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('d')
            ->addSelect('driver')
            ->join('d.driver', 'driver')
            ->andWhere('driver.active = true')
            ->andWhere('d.expiryAlertSentAt IS NULL')
            ->andWhere('d.expiresOn <= :until')
            ->setParameter('until', $until->setTime(0, 0))
            ->orderBy('d.expiresOn')
            ->getQuery()
            ->getResult();
    }
}

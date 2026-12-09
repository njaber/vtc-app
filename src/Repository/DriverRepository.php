<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Driver;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Driver>
 */
class DriverRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Driver::class);
    }

    /**
     * @return list<Driver>
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('d')
            ->orderBy('d.active', 'DESC')
            ->addOrderBy('d.lastName')
            ->getQuery()
            ->getResult();
    }

    public function activeQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.active = true')
            ->orderBy('d.lastName');
    }
}

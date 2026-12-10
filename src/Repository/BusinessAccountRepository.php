<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BusinessAccount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BusinessAccount>
 */
class BusinessAccountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BusinessAccount::class);
    }

    /**
     * @return list<BusinessAccount>
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('b')->orderBy('b.name')->getQuery()->getResult();
    }
}

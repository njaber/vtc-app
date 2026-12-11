<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\RideExpense;
use App\Entity\RideExpenseStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Twig\Attribute\AsTwigFunction;

/**
 * @extends ServiceEntityRepository<RideExpense>
 */
class RideExpenseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RideExpense::class);
    }

    /**
     * @return list<RideExpense>
     */
    public function findPending(): array
    {
        return $this->createQueryBuilder('e')
            ->addSelect('r', 'd')
            ->join('e.ride', 'r')
            ->leftJoin('r.driver', 'd')
            ->andWhere('e.status = :pending')
            ->setParameter('pending', RideExpenseStatus::Pending)
            ->orderBy('e.declaredAt')
            ->getQuery()
            ->getResult();
    }

    #[AsTwigFunction('pending_expenses_count')]
    public function countPending(): int
    {
        return $this->count(['status' => RideExpenseStatus::Pending]);
    }
}

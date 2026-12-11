<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\MaintenanceItem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MaintenanceItem>
 */
class MaintenanceItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MaintenanceItem::class);
    }

    /**
     * @return list<MaintenanceItem>
     */
    public function findPendingWithoutAlert(): array
    {
        return $this->createQueryBuilder('m')
            ->addSelect('v')
            ->join('m.vehicle', 'v')
            ->andWhere('m.doneOn IS NULL')
            ->andWhere('m.alertSentAt IS NULL')
            ->orderBy('m.dueOn')
            ->getQuery()
            ->getResult();
    }
}

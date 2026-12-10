<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\RideSeries;
use App\Entity\RideSeriesStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RideSeries>
 */
class RideSeriesRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RideSeries::class);
    }

    /**
     * @return list<RideSeries>
     */
    public function findActive(): array
    {
        return $this->findBy(['status' => RideSeriesStatus::Active], ['id' => 'ASC']);
    }

    /**
     * @return list<RideSeries>
     */
    public function findForCustomer(Customer $customer): array
    {
        return $this->findBy(['customer' => $customer], ['createdAt' => 'DESC']);
    }

    /**
     * @return list<RideSeries>
     */
    public function findAllWithCustomers(): array
    {
        return $this->createQueryBuilder('s')
            ->addSelect('c')
            ->join('s.customer', 'c')
            ->orderBy('s.status')
            ->addOrderBy('c.lastName')
            ->getQuery()
            ->getResult();
    }
}

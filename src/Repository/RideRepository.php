<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\Ride;
use App\Entity\RideStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Ride>
 */
class RideRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ride::class);
    }

    /**
     * @return list<Ride>
     */
    public function findByStatus(?RideStatus $status): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('c', 'd')
            ->join('r.customer', 'c')
            ->leftJoin('r.driver', 'd')
            ->orderBy('r.pickupAt', 'DESC');

        if (null !== $status) {
            $qb->andWhere('r.status = :status')->setParameter('status', $status);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<Ride>
     */
    public function findUpcoming(\DateTimeImmutable $from, int $limit): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('c', 'd')
            ->join('r.customer', 'c')
            ->leftJoin('r.driver', 'd')
            ->andWhere('r.pickupAt >= :from')
            ->andWhere('r.status IN (:open)')
            ->setParameter('from', $from)
            ->setParameter('open', [RideStatus::Booked, RideStatus::Assigned])
            ->orderBy('r.pickupAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Ride>
     */
    public function findForDriver(Driver $driver): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('c')
            ->join('r.customer', 'c')
            ->andWhere('r.driver = :driver')
            ->setParameter('driver', $driver)
            ->orderBy('r.pickupAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Ride>
     */
    public function findForCustomer(Customer $customer): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('d')
            ->leftJoin('r.driver', 'd')
            ->andWhere('r.customer = :customer')
            ->setParameter('customer', $customer)
            ->orderBy('r.pickupAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array<string, int>
     */
    public function countByStatus(): array
    {
        $counts = array_fill_keys(array_map(static fn (RideStatus $s) => $s->value, RideStatus::cases()), 0);

        $rows = $this->createQueryBuilder('r')
            ->select('r.status AS status, COUNT(r.id) AS total')
            ->groupBy('r.status')
            ->getQuery()
            ->getArrayResult();

        foreach ($rows as $row) {
            $status = $row['status'] instanceof RideStatus ? $row['status']->value : (string) $row['status'];
            $counts[$status] = (int) $row['total'];
        }

        return $counts;
    }

    public function driverHasConflict(Driver $driver, Ride $ride, \DateInterval $margin): bool
    {
        $count = $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.driver = :driver')
            ->andWhere('r != :ride')
            ->andWhere('r.status IN (:busy)')
            ->andWhere('r.pickupAt > :from AND r.pickupAt < :to')
            ->setParameter('driver', $driver)
            ->setParameter('ride', $ride)
            ->setParameter('busy', [RideStatus::Assigned, RideStatus::InProgress])
            ->setParameter('from', $ride->getPickupAt()->sub($margin))
            ->setParameter('to', $ride->getPickupAt()->add($margin))
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }
}

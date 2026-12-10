<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Driver;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Entity\VehicleCategory;
use App\Rating\RatingSummary;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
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
            ->orderBy('d.active', \SortDirection::Descending)
            ->addOrderBy('d.lastName')
            ->getQuery()
            ->getResult();
    }

    public function activeQueryBuilder(VehicleCategory $category): QueryBuilder
    {
        return $this->createQueryBuilder('d')
            ->addSelect('v')
            ->join('d.vehicle', 'v')
            ->andWhere('d.active = true')
            ->andWhere('v.category = :category')
            ->setParameter('category', $category)
            ->orderBy('d.lastName');
    }

    /**
     * @return list<Driver>
     */
    public function findActiveFor(VehicleCategory $category): array
    {
        return $this->activeQueryBuilder($category)->getQuery()->getResult();
    }

    /**
     * @return list<array{driver: Driver, rides: int, revenueCents: int, rating: ?float}>
     */
    public function performanceBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rows = $this->createQueryBuilder('d')
            ->select('d AS driver', 'COUNT(r.id) AS rides', 'SUM(r.priceCents) AS revenueCents', 'AVG(r.ratingStars) AS rating')
            ->join(Ride::class, 'r', Join::ON, 'r.driver = d')
            ->andWhere('r.status = :completed')
            ->andWhere('r.completedAt >= :from')
            ->andWhere('r.completedAt < :to')
            ->setParameter('completed', RideStatus::Completed)
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->groupBy('d.id')
            ->orderBy('revenueCents', \SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row) => [
            'driver' => $row['driver'],
            'rides' => (int) $row['rides'],
            'revenueCents' => (int) $row['revenueCents'],
            'rating' => null === $row['rating'] ? null : (float) $row['rating'],
        ], $rows);
    }

    /**
     * @return array<int, RatingSummary> indexed by driver id
     */
    public function ratingSummaries(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            'SELECT driver_id, AVG(rating_stars) AS average, COUNT(*) AS ratings FROM ride WHERE rating_stars IS NOT NULL AND driver_id IS NOT NULL GROUP BY driver_id',
        );

        $summaries = [];
        foreach ($rows as ['driver_id' => $driverId, 'average' => $average, 'ratings' => $count]) {
            if (is_numeric($driverId) && is_numeric($average) && is_numeric($count)) {
                $summaries[(int) $driverId] = new RatingSummary((float) $average, (int) $count);
            }
        }

        return $summaries;
    }
}

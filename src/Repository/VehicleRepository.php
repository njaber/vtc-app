<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Driver;
use App\Entity\Vehicle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Vehicle>
 */
class VehicleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Vehicle::class);
    }

    /**
     * @return list<array{vehicle: Vehicle, driver: ?Driver}>
     */
    public function findAllWithDriver(): array
    {
        $drivers = [];
        $withVehicle = $this->getEntityManager()->createQueryBuilder()
            ->select('d')
            ->from(Driver::class, 'd')
            ->andWhere('d.vehicle IS NOT NULL')
            ->getQuery()
            ->getResult();
        foreach ($withVehicle as $driver) {
            $drivers[(int) $driver->getVehicle()?->getId()] = $driver;
        }

        $vehicles = $this->createQueryBuilder('v')
            ->orderBy('v.category')
            ->addOrderBy('v.model')
            ->getQuery()
            ->getResult();

        return array_map(static fn (Vehicle $vehicle) => ['vehicle' => $vehicle, 'driver' => $drivers[$vehicle->getId()] ?? null], $vehicles);
    }

    public function availableForQueryBuilder(?Driver $driver): QueryBuilder
    {
        $qb = $this->createQueryBuilder('v')
            ->leftJoin(Driver::class, 'd', Join::ON, 'd.vehicle = v')
            ->orderBy('v.category')
            ->addOrderBy('v.model');

        if (null === $driver?->getId()) {
            return $qb->andWhere('d.id IS NULL');
        }

        return $qb->andWhere('d.id IS NULL OR d.id = :driver')->setParameter('driver', $driver->getId());
    }
}

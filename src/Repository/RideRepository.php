<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BusinessAccount;
use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\Ride;
use App\Entity\RideExpense;
use App\Entity\RideExpenseStatus;
use App\Entity\RideSeries;
use App\Entity\RideStatus;
use App\Entity\Tip;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\Tools\Pagination\Paginator;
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
            ->orderBy('r.pickupAt', \SortDirection::Descending);

        if (null !== $status) {
            $qb->andWhere('r.status = :status')->setParameter('status', $status);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Paginator<Ride>
     */
    public function paginate(?Customer $customer, ?Driver $driver, ?RideStatus $status, int $page, int $perPage): Paginator
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('c', 'd', 'i')
            ->join('r.customer', 'c')
            ->leftJoin('r.driver', 'd')
            ->leftJoin('r.invoice', 'i')
            ->orderBy('r.pickupAt', \SortDirection::Descending)
            ->addOrderBy('r.id', \SortDirection::Descending)
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if (null !== $customer) {
            $qb->andWhere('r.customer = :customer')->setParameter('customer', $customer);
        }
        if (null !== $driver) {
            $qb->andWhere('r.driver = :driver')->setParameter('driver', $driver);
        }
        if (null !== $status) {
            $qb->andWhere('r.status = :status')->setParameter('status', $status);
        }

        return new Paginator($qb->getQuery());
    }

    /**
     * @return list<Ride>
     */
    public function findScheduledBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('c', 'd')
            ->join('r.customer', 'c')
            ->leftJoin('r.driver', 'd')
            ->andWhere('r.pickupAt >= :from')
            ->andWhere('r.pickupAt < :to')
            ->andWhere('r.status != :cancelled')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->setParameter('cancelled', RideStatus::Cancelled)
            ->orderBy('r.pickupAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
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
            ->orderBy('r.pickupAt', \SortDirection::Ascending)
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
            ->orderBy('r.pickupAt', \SortDirection::Descending)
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
            ->orderBy('r.pickupAt', \SortDirection::Descending)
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
            ->getResult();

        foreach ($rows as $row) {
            $counts[$row['status']->value] = (int) $row['total'];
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

    /**
     * @return list<Ride>
     */
    public function findNeedingReminder(\DateTimeImmutable $now, \DateTimeImmutable $horizon, \DateTimeImmutable $bookedBefore): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('c', 'd')
            ->join('r.customer', 'c')
            ->leftJoin('r.driver', 'd')
            ->andWhere('r.reminderSentAt IS NULL')
            ->andWhere('r.status IN (:open)')
            ->andWhere('r.pickupAt > :now AND r.pickupAt <= :horizon')
            ->andWhere('r.bookedAt <= :bookedBefore')
            ->setParameter('open', [RideStatus::Booked, RideStatus::Assigned])
            ->setParameter('now', $now)
            ->setParameter('horizon', $horizon)
            ->setParameter('bookedBefore', $bookedBefore)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Ride>
     */
    public function findAwaitingRatingRequest(\DateTimeImmutable $completedBefore, \DateTimeImmutable $completedAfter): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('c')
            ->join('r.customer', 'c')
            ->join(User::class, 'u', Join::ON, 'u.customer = c')
            ->andWhere('r.status = :completed')
            ->andWhere('r.ratedAt IS NULL AND r.ratingRequestedAt IS NULL')
            ->andWhere('r.completedAt <= :before AND r.completedAt > :after')
            ->setParameter('completed', RideStatus::Completed)
            ->setParameter('before', $completedBefore)
            ->setParameter('after', $completedAfter)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Ride>
     */
    public function findRatedForDriver(Driver $driver, int $limit): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('c')
            ->join('r.customer', 'c')
            ->andWhere('r.driver = :driver')
            ->andWhere('r.ratingStars IS NOT NULL')
            ->setParameter('driver', $driver)
            ->orderBy('r.ratedAt', \SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Ride>
     */
    public function findUninvoicedBusinessRides(?\DateTimeImmutable $completedBefore = null, ?BusinessAccount $account = null): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('c', 'b')
            ->join('r.customer', 'c')
            ->join('c.businessAccount', 'b')
            ->andWhere('r.status = :completed OR r.cancellationFeeCents > 0')
            ->andWhere('r.invoice IS NULL')
            ->andWhere('NOT EXISTS (SELECT 1 FROM '.RideExpense::class.' e WHERE e.ride = r AND e.status = :pending)')
            ->setParameter('completed', RideStatus::Completed)
            ->setParameter('pending', RideExpenseStatus::Pending)
            ->orderBy('b.id')
            ->addOrderBy('r.pickupAt');

        if (null !== $completedBefore) {
            $qb->andWhere('COALESCE(r.completedAt, r.cancelledAt) < :before')->setParameter('before', $completedBefore);
        }
        if (null !== $account) {
            $qb->andWhere('b = :account')->setParameter('account', $account);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<Ride>
     */
    public function findUpcomingAssignedToVehicle(Vehicle $vehicle, \DateTimeImmutable $from): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.vehicle = :vehicle')
            ->andWhere('r.status = :assigned')
            ->andWhere('r.pickupAt >= :from')
            ->setParameter('vehicle', $vehicle)
            ->setParameter('assigned', RideStatus::Assigned)
            ->setParameter('from', $from)
            ->orderBy('r.pickupAt')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Ride>
     */
    public function findPayableForDriver(Driver $driver, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('r')
            ->leftJoin('r.invoice', 'i')
            ->andWhere('r.driver = :driver')
            ->andWhere('r.status = :completed OR r.cancellationFeeCents > 0')
            ->andWhere('COALESCE(r.completedAt, r.cancelledAt) >= :from')
            ->andWhere('COALESCE(r.completedAt, r.cancelledAt) < :until')
            ->andWhere('i.id IS NULL OR i.creditNote IS NULL')
            ->setParameter('driver', $driver)
            ->setParameter('completed', RideStatus::Completed)
            ->setParameter('from', $from)
            ->setParameter('until', $until)
            ->orderBy('r.pickupAt')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Driver>
     */
    public function findDriversToPayBetween(\DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('d')
            ->from(Driver::class, 'd')
            ->andWhere('EXISTS (SELECT 1 FROM '.Ride::class.' r WHERE r.driver = d AND (r.status = :completed OR r.cancellationFeeCents > 0) AND COALESCE(r.completedAt, r.cancelledAt) >= :from AND COALESCE(r.completedAt, r.cancelledAt) < :until)'
                .' OR EXISTS (SELECT 1 FROM '.Tip::class.' t WHERE t.driver = d AND t.paidAt >= :from AND t.paidAt < :until)')
            ->setParameter('completed', RideStatus::Completed)
            ->setParameter('from', $from)
            ->setParameter('until', $until)
            ->orderBy('d.lastName')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Ride>
     */
    public function findUpcomingInSeries(RideSeries $series, \DateTimeImmutable $after): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.series = :series')
            ->andWhere('r.pickupAt > :after')
            ->andWhere('r.status IN (:open)')
            ->setParameter('series', $series)
            ->setParameter('after', $after)
            ->setParameter('open', [RideStatus::Booked, RideStatus::Assigned])
            ->orderBy('r.pickupAt')
            ->getQuery()
            ->getResult();
    }

    /**
     * @param list<Driver> $drivers
     *
     * @return list<Ride>
     */
    public function findForDriversBetween(array $drivers, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.driver IN (:drivers)')
            ->andWhere('r.pickupAt >= :from')
            ->andWhere('r.pickupAt < :until')
            ->andWhere('r.status <> :cancelled')
            ->setParameter('drivers', $drivers)
            ->setParameter('from', $from)
            ->setParameter('until', $until)
            ->setParameter('cancelled', RideStatus::Cancelled)
            ->orderBy('r.pickupAt')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Ride>
     */
    public function findBusyForDriverBetween(Driver $driver, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.driver = :driver')
            ->andWhere('r.status IN (:busy)')
            ->andWhere('r.pickupAt > :from AND r.pickupAt < :until')
            ->setParameter('driver', $driver)
            ->setParameter('busy', [RideStatus::Assigned, RideStatus::InProgress])
            ->setParameter('from', $from)
            ->setParameter('until', $until)
            ->orderBy('r.pickupAt')
            ->getQuery()
            ->getResult();
    }
}

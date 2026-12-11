<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Driver;
use App\Entity\Ride;
use App\Entity\Tip;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Twig\Attribute\AsTwigFunction;

/**
 * @extends ServiceEntityRepository<Tip>
 */
class TipRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tip::class);
    }

    #[AsTwigFunction('ride_tip')]
    public function findForRide(Ride $ride): ?Tip
    {
        return $this->findOneBy(['ride' => $ride]);
    }

    /**
     * @return list<Tip>
     */
    public function findForDriverBetween(Driver $driver, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('t')
            ->addSelect('r')
            ->join('t.ride', 'r')
            ->andWhere('t.driver = :driver')
            ->andWhere('t.paidAt >= :from AND t.paidAt < :until')
            ->setParameter('driver', $driver)
            ->setParameter('from', $from)
            ->setParameter('until', $until)
            ->orderBy('t.paidAt')
            ->getQuery()
            ->getResult();
    }
}

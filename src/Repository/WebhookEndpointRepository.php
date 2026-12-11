<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\WebhookEndpoint;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WebhookEndpoint>
 */
final class WebhookEndpointRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WebhookEndpoint::class);
    }

    /**
     * @return list<WebhookEndpoint>
     */
    public function findActive(): array
    {
        return $this->createQueryBuilder('w')
            ->addSelect('o')
            ->join('w.owner', 'o')
            ->where('w.disabledAt IS NULL')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<WebhookEndpoint>
     */
    public function findForOwner(?User $owner): array
    {
        $qb = $this->createQueryBuilder('w')
            ->addSelect('o')
            ->join('w.owner', 'o')
            ->orderBy('w.createdAt', \SortDirection::Descending);

        if (null !== $owner) {
            $qb->where('w.owner = :owner')->setParameter('owner', $owner);
        }

        return $qb->getQuery()->getResult();
    }

    public function countForOwner(User $owner): int
    {
        return $this->count(['owner' => $owner]);
    }
}

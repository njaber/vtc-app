<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\WebhookDelivery;
use App\Entity\WebhookEndpoint;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<WebhookDelivery>
 */
final class WebhookDeliveryRepository extends ServiceEntityRepository
{
    public const string RETENTION = '-30 days';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WebhookDelivery::class);
    }

    /**
     * @return list<WebhookDelivery>
     */
    public function findLatestFor(WebhookEndpoint $endpoint, int $limit = 50): array
    {
        return $this->findBy(['endpoint' => $endpoint], ['createdAt' => 'DESC', 'id' => 'DESC'], $limit);
    }

    public function deleteBefore(\DateTimeImmutable $limit): int
    {
        return $this->createQueryBuilder('d')
            ->delete()
            ->where('d.createdAt < :limit')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->execute();
    }
}

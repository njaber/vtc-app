<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AuditCategory;
use App\Entity\AuditLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Twig\Attribute\AsTwigFunction;

/**
 * @extends ServiceEntityRepository<AuditLog>
 */
final class AuditLogRepository extends ServiceEntityRepository
{
    public const int PAGE_SIZE = 50;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLog::class);
    }

    /**
     * @return list<AuditLog>
     */
    public function search(?AuditCategory $category, ?string $query, int $page): array
    {
        $qb = $this->createQueryBuilder('a')
            ->orderBy('a.occurredAt', \SortDirection::Descending)
            ->addOrderBy('a.id', \SortDirection::Descending)
            ->setFirstResult(($page - 1) * self::PAGE_SIZE)
            ->setMaxResults(self::PAGE_SIZE + 1);

        if (null !== $category) {
            $conditions = [];
            foreach ($category->prefixes() as $i => $prefix) {
                $conditions[] = 'a.action LIKE :prefix'.$i;
                $qb->setParameter('prefix'.$i, $prefix.'%');
            }
            $qb->andWhere(implode(' OR ', $conditions));
        }
        if (null !== $query && '' !== trim($query)) {
            $qb->andWhere('LOWER(a.summary) LIKE :q OR LOWER(a.actor) LIKE :q')
                ->setParameter('q', '%'.addcslashes(mb_strtolower(trim($query)), '%_').'%');
        }

        /* @var list<AuditLog> */
        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<AuditLog>
     */
    #[AsTwigFunction('audit_history')]
    public function findForSubject(string $type, ?int $id): array
    {
        if (null === $id) {
            return [];
        }

        return $this->findBy(['subjectType' => $type, 'subjectId' => $id], ['occurredAt' => 'DESC', 'id' => 'DESC'], 100);
    }

    public function deleteBefore(\DateTimeImmutable $limit): int
    {
        return $this->createQueryBuilder('a')
            ->delete()
            ->where('a.occurredAt < :limit')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->execute();
    }
}

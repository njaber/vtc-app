<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PromoCode;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PromoCode>
 */
class PromoCodeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PromoCode::class);
    }

    public function findOneByCode(string $code): ?PromoCode
    {
        return $this->findOneBy(['code' => PromoCode::normalize($code)]);
    }

    /**
     * @return list<PromoCode>
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('p')
            ->orderBy('p.active', \SortDirection::Descending)
            ->addOrderBy('p.code')
            ->getQuery()
            ->getResult();
    }

    public function tryIncrementUses(PromoCode $promoCode): bool
    {
        $updated = $this->getEntityManager()->createQuery(
            'UPDATE '.PromoCode::class.' p SET p.usesCount = p.usesCount + 1 WHERE p.id = :id AND (p.maxUses IS NULL OR p.usesCount < p.maxUses)',
        )->setParameter('id', $promoCode->getId())->execute();
        $this->getEntityManager()->refresh($promoCode);

        return 1 === $updated;
    }

    public function decrementUses(PromoCode $promoCode): void
    {
        $this->getEntityManager()->createQuery(
            'UPDATE '.PromoCode::class.' p SET p.usesCount = p.usesCount - 1 WHERE p.id = :id AND p.usesCount > 0',
        )->setParameter('id', $promoCode->getId())->execute();
        $this->getEntityManager()->refresh($promoCode);
    }

    /**
     * @return array<int, int>
     */
    public function discountTotalsCents(): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            "SELECT promo_code_id, SUM(discount_cents) AS total FROM ride WHERE promo_code_id IS NOT NULL AND status <> 'cancelled' GROUP BY promo_code_id",
        );

        $totals = [];
        foreach ($rows as ['promo_code_id' => $id, 'total' => $total]) {
            if (is_numeric($id) && is_numeric($total)) {
                $totals[(int) $id] = (int) $total;
            }
        }

        return $totals;
    }
}

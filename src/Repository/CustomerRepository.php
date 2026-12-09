<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Customer>
 */
class CustomerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Customer::class);
    }

    /**
     * @return list<Customer>
     */
    public function search(?string $term): array
    {
        $qb = $this->createQueryBuilder('c')->orderBy('c.lastName')->addOrderBy('c.firstName');

        if (null !== $term && '' !== trim($term)) {
            $qb->andWhere('LOWER(c.firstName) LIKE :t OR LOWER(c.lastName) LIKE :t OR LOWER(c.email) LIKE :t OR c.phone LIKE :t OR LOWER(c.company) LIKE :t')
                ->setParameter('t', '%'.mb_strtolower(trim($term)).'%');
        }

        return $qb->getQuery()->getResult();
    }
}

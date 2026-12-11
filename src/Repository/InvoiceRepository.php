<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\Invoice;
use App\Entity\InvoicePaymentStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Invoice>
 */
class InvoiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invoice::class);
    }

    /**
     * @return list<Invoice>
     */
    public function findByPaymentStatus(?InvoicePaymentStatus $status): array
    {
        $qb = $this->createQueryBuilder('i')
            ->addSelect('r')
            ->leftJoin('i.rides', 'r')
            ->orderBy('i.issuedAt', \SortDirection::Descending)
            ->addOrderBy('i.id', \SortDirection::Descending);

        match ($status) {
            InvoicePaymentStatus::Unpaid => $qb->andWhere('i.creditNote IS NULL AND i.paidCents = 0'),
            InvoicePaymentStatus::PartiallyPaid => $qb->andWhere('i.creditNote IS NULL AND i.paidCents > 0 AND i.paidCents < i.totalCents'),
            InvoicePaymentStatus::Paid => $qb->andWhere('i.creditNote IS NULL AND i.paidCents = i.totalCents'),
            InvoicePaymentStatus::Cancelled => $qb->andWhere('i.creditNote IS NOT NULL'),
            null => null,
        };

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<Invoice>
     */
    public function findForCustomer(Customer $customer): array
    {
        $qb = $this->createQueryBuilder('i')
            ->andWhere('i.customer = :customer')
            ->setParameter('customer', $customer);
        if (null !== $customer->getBusinessAccount()) {
            $qb->orWhere('i.businessAccount = :account')->setParameter('account', $customer->getBusinessAccount());
        }

        return $qb
            ->orderBy('i.issuedAt', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    public function outstandingCents(): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COALESCE(SUM(i.totalCents - i.paidCents), 0)')
            ->andWhere('i.creditNote IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function lastNumberForYear(int $year): ?string
    {
        $number = $this->createQueryBuilder('i')
            ->select('MAX(i.number)')
            ->andWhere('i.number LIKE :prefix')
            ->setParameter('prefix', \sprintf('F-%d-%%', $year))
            ->getQuery()
            ->getSingleScalarResult();

        return \is_string($number) ? $number : null;
    }

    /**
     * @return array<string, int> invoiced cents by month (Y-m), disbursements and cancelled invoices excluded
     */
    public function monthlyRevenueCents(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rows = $this->getEntityManager()->getConnection()->fetchAllKeyValue(
            "SELECT to_char(date_trunc('month', issued_at), 'YYYY-MM'), SUM(total_cents - disbursement_cents)
             FROM invoice WHERE credit_note_id IS NULL AND issued_at >= :from AND issued_at < :to GROUP BY 1",
            ['from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s')],
        );

        $cents = [];
        foreach ($rows as $month => $total) {
            $cents[(string) $month] = is_numeric($total) ? (int) $total : 0;
        }

        return $cents;
    }

    public function revenueCentsBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COALESCE(SUM(i.totalCents - i.disbursementCents), 0)')
            ->andWhere('i.creditNote IS NULL')
            ->andWhere('i.issuedAt >= :from AND i.issuedAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return iterable<array{number: string, issuedAt: \DateTimeImmutable, billedName: string, billedCompany: ?string, billedEmail: string, description: string, totalCents: int, disbursementCents: int, vatRate: int, paidCents: int, creditNoteNumber: ?string}>
     */
    public function iterateIssuedBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): iterable
    {
        return $this->createQueryBuilder('i')
            ->select('i.number', 'i.issuedAt', 'i.billedName', 'i.billedCompany', 'i.billedEmail', 'i.description', 'i.totalCents', 'i.disbursementCents', 'i.vatRate', 'i.paidCents', 'c.number AS creditNoteNumber')
            ->leftJoin('i.creditNote', 'c')
            ->andWhere('i.issuedAt >= :from AND i.issuedAt < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('i.number', \SortDirection::Ascending)
            ->getQuery()
            ->toIterable();
    }

    /**
     * @return list<Invoice>
     */
    public function findDueForReminder(\DateTimeImmutable $now): array
    {
        $threshold = $now->modify(str_replace('+', '-', Invoice::REMINDER_INTERVAL));

        return $this->createQueryBuilder('i')
            ->andWhere('i.creditNote IS NULL')
            ->andWhere('i.paidCents < i.totalCents')
            ->andWhere('i.reminderCount < :max')
            ->andWhere('COALESCE(i.lastReminderAt, i.dueAt) <= :threshold')
            ->setParameter('max', Invoice::MAX_REMINDERS)
            ->setParameter('threshold', $threshold)
            ->orderBy('i.issuedAt', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}

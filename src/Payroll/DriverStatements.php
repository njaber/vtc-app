<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Billing\InvoiceNumberGenerator;
use App\Entity\Driver;
use App\Entity\DriverStatement;
use App\Payroll\Event\DriverStatementIssued;
use App\Repository\DriverStatementRepository;
use App\Repository\RideRepository;
use App\Repository\TipRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class DriverStatements
{
    public function __construct(
        private RideRepository $rides,
        private TipRepository $tips,
        private DriverStatementRepository $statements,
        private InvoiceNumberGenerator $numbers,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
        #[Autowire(env: 'int:APP_DRIVER_COMMISSION')]
        private int $commissionRate,
        #[Autowire(env: 'int:APP_VAT_RATE')]
        private int $vatRate,
    ) {
    }

    public static function monthOf(\DateTimeImmutable $day): \DateTimeImmutable
    {
        return $day->modify('first day of this month')->setTime(0, 0);
    }

    public function previousMonth(): \DateTimeImmutable
    {
        return self::monthOf($this->clock->now())->modify('-1 month');
    }

    public function earnings(Driver $driver, \DateTimeImmutable $month): DriverEarnings
    {
        $month = self::monthOf($month);

        $until = $month->modify('+1 month');

        return DriverEarnings::of(
            $this->rides->findPayableForDriver($driver, $month, $until),
            $this->commissionRate,
            $this->vatRate,
            $this->tips->findForDriverBetween($driver, $month, $until),
        );
    }

    /**
     * @return list<DriverStatement>
     */
    public function issueForMonth(\DateTimeImmutable $month): array
    {
        $month = self::monthOf($month);
        if ($month >= self::monthOf($this->clock->now())) {
            throw new \DomainException('Un relevé ne s\'émet qu\'une fois le mois terminé.');
        }

        $issued = $this->entityManager->wrapInTransaction(function () use ($month): array {
            $issued = [];
            foreach ($this->rides->findDriversToPayBetween($month, $month->modify('+1 month')) as $driver) {
                if ($this->statements->existsFor($driver, $month)) {
                    continue;
                }

                $earnings = $this->earnings($driver, $month);
                if ($earnings->isEmpty()) {
                    continue;
                }

                $issuedAt = $this->clock->now();
                $statement = new DriverStatement($this->numbers->nextDriverStatement($issuedAt), $driver, $month, $earnings, $issuedAt);
                $this->entityManager->persist($statement);
                $this->entityManager->flush();
                $issued[] = $statement;
            }

            return $issued;
        });

        foreach ($issued as $statement) {
            $this->eventDispatcher->dispatch(new DriverStatementIssued($statement));
        }

        return $issued;
    }
}

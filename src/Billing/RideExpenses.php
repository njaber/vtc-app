<?php

declare(strict_types=1);

namespace App\Billing;

use App\Billing\Event\RideExpenseDeclared;
use App\Billing\Event\RideExpenseReviewed;
use App\Compliance\DocumentStorage;
use App\Entity\Ride;
use App\Entity\RideExpense;
use App\Shared\Money;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

final readonly class RideExpenses
{
    public function __construct(
        private DocumentStorage $storage,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function declare(Ride $ride, RideExpenseData $data): RideExpense
    {
        if (null === $data->type || null === $data->amountCents) {
            throw new \InvalidArgumentException('Frais incomplet.');
        }
        if (!$ride->canReceiveExpenses()) {
            throw new \DomainException('Cette course ne peut plus recevoir de frais.');
        }

        $receipt = null === $data->receipt ? null : $this->storage->store($data->receipt);
        try {
            $expense = $ride->declareExpense($data->type, Money::fromCents($data->amountCents), $data->description, $receipt, $this->clock->now());
        } catch (\DomainException $e) {
            if (null !== $receipt) {
                $this->storage->delete($receipt);
            }

            throw $e;
        }

        $this->entityManager->persist($expense);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new RideExpenseDeclared($expense));

        return $expense;
    }

    public function approve(RideExpense $expense): void
    {
        $this->review($expense, fn () => $expense->approve($this->clock->now()));
    }

    public function reject(RideExpense $expense, string $reason): void
    {
        $this->review($expense, fn () => $expense->reject($reason, $this->clock->now()));
    }

    private function review(RideExpense $expense, callable $decision): void
    {
        $this->entityManager->wrapInTransaction(function () use ($expense, $decision): void {
            $decision();
            $this->entityManager->flush();
            $this->eventDispatcher->dispatch(new RideExpenseReviewed($expense));
        });
    }
}

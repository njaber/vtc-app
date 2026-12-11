<?php

declare(strict_types=1);

namespace App\Quoting;

use App\Booking\RideBooker;
use App\Entity\Customer;
use App\Entity\Quote;
use App\Entity\Ride;
use App\Repository\CustomerRepository;
use App\Repository\QuoteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class QuoteResponses
{
    public function __construct(
        private RideBooker $booker,
        private CustomerRepository $customers,
        private QuoteRepository $quotes,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function accept(Quote $quote): Ride
    {
        $quote->ensureOpen($this->clock->now());

        return $this->booker->bookFromQuote($quote, $this->customerFor($quote));
    }

    public function decline(Quote $quote): void
    {
        $quote->decline($this->clock->now());
        $this->entityManager->flush();
    }

    public function cancel(Quote $quote): void
    {
        $quote->cancel($this->clock->now());
        $this->entityManager->flush();
    }

    public function expireDue(): int
    {
        $now = $this->clock->now();
        $expired = 0;
        foreach ($this->quotes->findSentValidBefore($now) as $quote) {
            $expired += (int) $quote->expire($now);
        }
        $this->entityManager->flush();

        return $expired;
    }

    private function customerFor(Quote $quote): Customer
    {
        $customer = $quote->getCustomer() ?? $this->customers->findOneBy(['email' => $quote->getEmail()]);
        if (null === $customer) {
            $customer = $quote->getProspect()->toCustomer();
            $this->entityManager->persist($customer);
        }

        return $customer;
    }
}

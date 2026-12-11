<?php

declare(strict_types=1);

namespace App\Quoting;

use App\Billing\InvoiceNumberGenerator;
use App\Entity\Quote;
use App\Pricing\PriceCalculator;
use App\Pricing\TimeSurcharges;
use App\Quoting\Event\QuoteIssued;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class QuoteIssuer
{
    public const string RESPONSE_CUTOFF = '-2 hours';

    public function __construct(
        private PriceCalculator $priceCalculator,
        private TimeSurcharges $timeSurcharges,
        private InvoiceNumberGenerator $numbers,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
        #[Autowire(env: 'int:APP_VAT_RATE')]
        private int $vatRate,
    ) {
    }

    public function issue(QuoteRequest $request): Quote
    {
        if (null === $request->pickupAt) {
            throw new \InvalidArgumentException('Devis incomplet.');
        }

        $issuedAt = $this->clock->now();
        $trip = $request->trip();
        $validUntil = min($issuedAt->modify(\sprintf('+%d days', $request->validityDays)), $request->pickupAt->modify(self::RESPONSE_CUTOFF));

        $quote = new Quote(
            number: $this->numbers->nextQuote($issuedAt),
            prospect: $request->prospect(),
            customer: $request->customer,
            pickupAddress: (string) $request->pickupAddress,
            stops: $request->cleanStops(),
            dropoffAddress: (string) $request->dropoffAddress,
            pickupAt: $request->pickupAt,
            trip: $trip,
            price: $this->priceCalculator->priceFor($trip),
            surcharge: $this->timeSurcharges->forTrip($trip),
            passengers: $request->passengers,
            notes: $request->notes,
            vatRate: $this->vatRate,
            issuedAt: $issuedAt,
            validUntil: $validUntil,
        );

        $this->entityManager->persist($quote);
        $this->entityManager->flush();
        $this->eventDispatcher->dispatch(new QuoteIssued($quote));

        return $quote;
    }
}

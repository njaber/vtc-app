<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Quote;
use App\Entity\QuoteStatus;
use App\Pricing\Trip;
use App\Quoting\InvalidQuoteResponse;
use App\Quoting\Prospect;
use App\Shared\Money;
use App\Tests\Unit\RideFactory;
use PHPUnit\Framework\TestCase;

final class QuoteTest extends TestCase
{
    public function testAcceptanceLinksTheRideAndClosesTheQuote(): void
    {
        $quote = self::quote();
        $ride = RideFactory::ride();

        $quote->accept($ride, new \DateTimeImmutable('2026-12-12 10:00'));

        self::assertSame(QuoteStatus::Accepted, $quote->getStatus());
        self::assertSame($ride, $quote->getRide());
        self::assertFalse($quote->isOpen(new \DateTimeImmutable('2026-12-12 10:01')));

        $this->expectException(InvalidQuoteResponse::class);
        $quote->decline(new \DateTimeImmutable('2026-12-12 11:00'));
    }

    public function testNoAnswerAfterValidity(): void
    {
        $quote = self::quote();
        $late = new \DateTimeImmutable('2026-12-20 18:00:01');

        self::assertSame(QuoteStatus::Expired, $quote->statusOn($late));
        self::assertSame(QuoteStatus::Sent, $quote->getStatus());

        $this->expectException(InvalidQuoteResponse::class);
        $this->expectExceptionMessage('Ce devis a expiré le 20/12/2026 à 18:00.');
        $quote->accept(RideFactory::ride(), $late);
    }

    public function testExpireOnlyOpenQuotesPastValidity(): void
    {
        $quote = self::quote();

        self::assertFalse($quote->expire(new \DateTimeImmutable('2026-12-20 17:00')));
        self::assertTrue($quote->expire(new \DateTimeImmutable('2026-12-21 08:00')));
        self::assertSame(QuoteStatus::Expired, $quote->getStatus());
        self::assertSame('2026-12-20 18:00', $quote->getClosedAt()?->format('Y-m-d H:i'));
        self::assertFalse($quote->expire(new \DateTimeImmutable('2026-12-22')));
    }

    public function testTotalsWithVat(): void
    {
        $quote = self::quote();

        self::assertSame(5500, $quote->getTotalIncludingTax()->cents);
        self::assertSame(5000, $quote->getTotalExcludingTax()->cents);
        self::assertSame(500, $quote->getVatAmount()->cents);
        self::assertSame(1, $quote->getTrip()->stops);
    }

    public function testValidityCannotOutlastThePickup(): void
    {
        $this->expectException(\DomainException::class);

        self::quote(validUntil: '2026-12-20 21:00');
    }

    private static function quote(string $validUntil = '2026-12-20 18:00'): Quote
    {
        return new Quote(
            number: 'D-2026-00001',
            prospect: new Prospect('Paul', 'Durand', 'Paul.Durand@Example.com ', '06 00 00 00 00'),
            customer: null,
            pickupAddress: 'Gare de Lyon, Paris',
            stops: ['Bastille'],
            dropoffAddress: 'Orly',
            pickupAt: new \DateTimeImmutable('2026-12-20 20:00'),
            trip: new Trip(20, toAirport: true, stops: 1),
            price: Money::fromCents(5500),
            surcharge: null,
            passengers: 2,
            notes: null,
            vatRate: 10,
            issuedAt: new \DateTimeImmutable('2026-12-11 09:00'),
            validUntil: new \DateTimeImmutable($validUntil),
        );
    }
}

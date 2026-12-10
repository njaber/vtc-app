<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Booking\RideBooker;
use App\Booking\RideBooking;
use App\Entity\Customer;
use App\Entity\PromoCode;
use App\Entity\Ride;
use App\Promotion\InvalidPromoCode;
use App\Promotion\PromoCodes;

final class PromoCodeTest extends AppWebTestCase
{
    public function testAdminCreatesACodeAndBooksWithIt(): void
    {
        $this->logIn();
        $this->client->request('GET', '/admin/codes-promo/nouveau');
        $this->client->submitForm('Enregistrer', [
            'promo_code[code]' => 'bienvenue10',
            'promo_code[discountPercent]' => '10',
            'promo_code[maxUses]' => '100',
        ]);
        self::assertResponseRedirects('/admin/codes-promo', 303);

        $customer = $this->createCustomer();
        $this->client->request('GET', '/admin/courses/nouvelle?client='.$customer->getId());
        $this->client->submitForm('Réserver', $this->bookingFields(['ride_booking[promoCode]' => ' Bienvenue10 ']));
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', '23,94');
        self::assertSelectorTextContains('main', 'BIENVENUE10 : −2,66');

        $ride = $this->findOne(Ride::class);
        self::assertSame(2660, $ride->getListPrice()->cents);
        self::assertSame(1, $this->findOne(PromoCode::class)->getUsesCount());

        $this->client->request('GET', '/admin/codes-promo');
        self::assertSelectorTextContains('td.num', '1 / 100');
        self::assertAnySelectorTextContains('td', '2,66 €');
    }

    public function testInvalidCodesAreRejectedOnTheForm(): void
    {
        $this->createCode('EXPIRE', validUntil: '-1 day');
        $this->logIn();
        $customer = $this->createCustomer();

        foreach (['INCONNU', 'EXPIRE'] as $code) {
            $this->client->request('GET', '/admin/courses/nouvelle?client='.$customer->getId());
            $this->client->submitForm('Réserver', $this->bookingFields(['ride_booking[promoCode]' => $code]));
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('main', 'Ce code promo n\'existe pas ou n\'est plus valable.');
        }
        self::assertSame(0, $this->entityManager()->getRepository(Ride::class)->count());
    }

    public function testMaxUsesIsEnforcedAndCancellationGivesTheUseBack(): void
    {
        $this->createCode('UNIQUE', maxUses: 1);
        $promoCodes = static::getContainer()->get(PromoCodes::class);
        $customer = $this->createCustomer();

        $ride = $this->bookRideWithCode($customer, 'UNIQUE');
        self::assertNull($promoCodes->findUsable('UNIQUE'));

        try {
            $promoCodes->redeem('UNIQUE');
            self::fail('Le code épuisé a été accepté.');
        } catch (InvalidPromoCode $e) {
            self::assertStringContainsString('UNIQUE', $e->getMessage());
        }

        $this->workflow()->cancel($ride);
        $this->entityManager()->clear();
        self::assertSame(0, $this->findOne(PromoCode::class)->getUsesCount());
        self::assertNotNull($promoCodes->findUsable('unique'));
    }

    public function testRedeemRefusesWhenTheLastUseIsTakenConcurrently(): void
    {
        $code = $this->createCode('DERNIER', maxUses: 1);
        $promoCodes = static::getContainer()->get(PromoCodes::class);
        self::assertNotNull($promoCodes->findUsable('DERNIER'));

        $this->entityManager()->getConnection()->executeStatement('UPDATE promo_code SET uses_count = 1 WHERE id = ?', [$code->getId()]);

        $this->expectExceptionObject(InvalidPromoCode::exhausted('DERNIER'));
        $promoCodes->redeem('DERNIER');
    }

    public function testEstimateAppliesTheCode(): void
    {
        $this->createCode('MOINS5', cents: 500);

        $this->client->request('GET', '/api/estimation?distanceKm=12&code=moins5');
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame(2160, $data['priceInCents']);
        self::assertSame(2660, $data['listPriceInCents']);
        self::assertSame('MOINS5', $data['promoCode']);
        self::assertNull($data['promoError']);

        $this->client->request('GET', '/api/estimation?distanceKm=12&code=FAUX');
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame(2660, $data['priceInCents']);
        self::assertSame('Code promo non valable.', $data['promoError']);
    }

    private function bookRideWithCode(Customer $customer, string $code): Ride
    {
        $booking = new RideBooking();
        $booking->customer = $customer;
        $booking->pickupAddress = 'Gare de Lyon, Paris';
        $booking->dropoffAddress = 'Montreuil';
        $booking->pickupAt = new \DateTimeImmutable('+1 day');
        $booking->distanceKm = 12;
        $booking->promoCode = $code;

        return static::getContainer()->get(RideBooker::class)->book($booking);
    }

    /**
     * @param array<string, string> $extra
     *
     * @return array<string, string>
     */
    private function bookingFields(array $extra): array
    {
        return [
            'ride_booking[pickupAddress]' => 'Gare de Lyon, Paris',
            'ride_booking[dropoffAddress]' => 'Montreuil',
            'ride_booking[pickupAt]' => new \DateTimeImmutable('+1 day')->format('Y-m-d\TH:i'),
            'ride_booking[distanceKm]' => '12',
        ] + $extra;
    }

    private function createCode(string $code, ?int $percent = null, ?int $cents = null, ?int $maxUses = null, ?string $validUntil = null): PromoCode
    {
        $promoCode = new PromoCode();
        $promoCode->setCode($code);
        $promoCode->setDiscountPercent(null === $cents ? ($percent ?? 10) : null);
        $promoCode->setDiscountCents($cents);
        $promoCode->setMaxUses($maxUses);
        $promoCode->setValidUntil(null === $validUntil ? null : new \DateTimeImmutable($validUntil));
        $this->entityManager()->persist($promoCode);
        $this->entityManager()->flush();

        return $promoCode;
    }
}

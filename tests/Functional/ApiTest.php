<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ApiToken;
use App\Entity\PromoCode;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Entity\User;
use App\Security\ApiTokenIssuer;
use Symfony\Component\PropertyAccess\PropertyAccess;

final class ApiTest extends AppWebTestCase
{
    public function testTokenIsRequired(): void
    {
        $this->client->request('GET', '/api/v1/moi');
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/api/v1/moi', server: ['HTTP_AUTHORIZATION' => 'Bearer vtc_invalide']);
        self::assertResponseStatusCodeSame(401);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $user = $this->customerUser();
        $this->entityManager()->persist(new ApiToken($user, 'ancien', 'vtc_expire', new \DateTimeImmutable('-100 days'), new \DateTimeImmutable('-10 days')));
        $this->entityManager()->flush();

        $this->client->request('GET', '/api/v1/moi', server: ['HTTP_AUTHORIZATION' => 'Bearer vtc_expire']);

        self::assertResponseStatusCodeSame(401);
    }

    public function testMe(): void
    {
        $this->api('GET', '/api/v1/moi', $this->customerUser());

        self::assertResponseIsSuccessful();
        self::assertSame(['email' => 'claire@example.com', 'profile' => 'customer', 'name' => 'Claire Martin', 'emailVerified' => true], $this->value(''));
    }

    public function testCustomerListsOnlyOwnRides(): void
    {
        $user = $this->customerUser();
        $this->bookRide($user->getCustomer() ?? self::fail());
        $this->bookRide($this->createCustomer('other@example.com'));

        $this->api('GET', '/api/v1/courses', $user);

        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->value('[total]'));
        self::assertSame('Claire Martin', $this->value('[items][0][customer]'));
        self::assertSame(2660, $this->value('[items][0][price][cents]'));
        self::assertTrue($this->value('[items][0][cancellable]'));
    }

    public function testBookRide(): void
    {
        $user = $this->customerUser();

        $this->api('POST', '/api/v1/courses', $user, [
            'pickupAddress' => 'Gare de Lyon, Paris',
            'dropoffAddress' => 'Aéroport Paris-Orly',
            'pickupAt' => new \DateTimeImmutable('+3 days')->format(\DATE_ATOM),
            'distanceKm' => 19,
            'toAirport' => true,
            'customer' => ['id' => 999],
        ]);

        self::assertResponseStatusCodeSame(201);
        $ride = $this->findOne(Ride::class);
        self::assertSame($user->getCustomer(), $ride->getCustomer());
        self::assertResponseHeaderSame('Location', 'http://localhost/api/v1/courses/'.$ride->getId());
        self::assertSame(5500, $this->value('[price][cents]'));
        self::assertEmailCount(1);
    }

    public function testInvalidBookingReturnsViolations(): void
    {
        $this->api('POST', '/api/v1/courses', $this->customerUser(), [
            'pickupAddress' => '',
            'dropoffAddress' => 'Orly',
            'pickupAt' => '2020-01-01T10:00:00+01:00',
            'distanceKm' => -3,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('pickupAddress', $this->value('[violations][0][propertyPath]'));
        self::assertSame('pickupAt', $this->value('[violations][1][propertyPath]'));
        self::assertSame('distanceKm', $this->value('[violations][2][propertyPath]'));
    }

    public function testBookWithAPromoCode(): void
    {
        $promoCode = new PromoCode();
        $promoCode->setCode('AEROPORT');
        $promoCode->setDiscountCents(1000);
        $this->entityManager()->persist($promoCode);
        $this->entityManager()->flush();
        $user = $this->customerUser();
        $booking = [
            'pickupAddress' => 'Gare de Lyon, Paris',
            'dropoffAddress' => 'Aéroport Paris-Orly',
            'pickupAt' => new \DateTimeImmutable('+3 days')->format(\DATE_ATOM),
            'distanceKm' => 19,
            'toAirport' => true,
        ];

        $this->api('POST', '/api/v1/courses', $user, $booking + ['promoCode' => 'FAUX']);
        self::assertResponseStatusCodeSame(422);

        $this->api('POST', '/api/v1/courses', $this->findOne(User::class, ['email' => $user->getEmail()]), $booking + ['promoCode' => 'aeroport']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(4500, $this->value('[price][cents]'));
        self::assertSame(5500, $this->value('[listPrice][cents]'));
        self::assertSame('AEROPORT', $this->value('[promoCode]'));
    }

    public function testBookAVanForSixPassengers(): void
    {
        $user = $this->customerUser();
        $booking = [
            'pickupAddress' => '3 place de la Bastille, Paris',
            'dropoffAddress' => 'Montreuil',
            'pickupAt' => new \DateTimeImmutable('+3 days')->format(\DATE_ATOM),
            'distanceKm' => 12,
            'passengers' => 6,
        ];

        $this->api('POST', '/api/v1/courses', $user, $booking);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('passengers', $this->value('[violations][0][propertyPath]'));

        $this->api('POST', '/api/v1/courses', $user, $booking + ['vehicleCategory' => 'van']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('van', $this->value('[vehicleCategory]'));
        self::assertSame('Van', $this->value('[vehicleCategoryLabel]'));
        self::assertSame(3458, $this->value('[price][cents]'));
    }

    public function testUnverifiedCustomerCannotBook(): void
    {
        $user = $this->customerUser(verified: false);

        $this->api('POST', '/api/v1/courses', $user, ['pickupAddress' => 'A', 'dropoffAddress' => 'B', 'pickupAt' => new \DateTimeImmutable('+1 day')->format(\DATE_ATOM), 'distanceKm' => 5]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testDriverCannotBook(): void
    {
        $driverUser = User::forDriver($this->createDriver());
        $this->persistUser($driverUser);

        $this->api('POST', '/api/v1/courses', $driverUser, []);

        self::assertResponseStatusCodeSame(403);
    }

    public function testRidesOfOthersAreHidden(): void
    {
        $ride = $this->bookRide($this->createCustomer('other@example.com'));

        $this->api('GET', '/api/v1/courses/'.$ride->getId(), $this->customerUser());

        self::assertResponseStatusCodeSame(404);
    }

    public function testCancelRide(): void
    {
        $user = $this->customerUser();
        $ride = $this->bookRide($user->getCustomer() ?? self::fail());

        $this->api('POST', '/api/v1/courses/'.$ride->getId().'/annulation', $user);
        self::assertResponseIsSuccessful();
        self::assertSame('cancelled', $this->value('[status]'));
        self::assertSame(1330, $this->value('[cancellationFee][cents]'), 'Annulée moins de 24 h avant : frais d\'annulation tardive.');
        self::assertSame(RideStatus::Cancelled, $this->findOne(Ride::class, ['id' => $ride->getId()])->getStatus());

        $this->api('POST', '/api/v1/courses/'.$ride->getId().'/annulation', $user);
        self::assertResponseStatusCodeSame(409);
    }

    public function testRateACompletedRide(): void
    {
        $user = $this->customerUser();
        $ride = $this->bookRide($user->getCustomer() ?? self::fail(), '+1 hour');

        $this->api('POST', '/api/v1/courses/'.$ride->getId().'/note', $user, ['stars' => 5]);
        self::assertResponseStatusCodeSame(409);

        $user = $this->findOne(User::class, ['email' => $user->getEmail()]);
        $ride = $this->findOne(Ride::class, ['id' => $ride->getId()]);
        $this->workflow()->assign($ride, $this->createDriver());
        $this->workflow()->start($ride);
        $this->workflow()->complete($ride);

        $this->api('POST', '/api/v1/courses/'.$ride->getId().'/note', $user, ['stars' => 9]);
        self::assertResponseStatusCodeSame(422);

        $user = $this->findOne(User::class, ['email' => $user->getEmail()]);
        $this->api('POST', '/api/v1/courses/'.$ride->getId().'/note', $user, ['stars' => 5, 'comment' => 'Parfait']);
        self::assertResponseIsSuccessful();
        self::assertSame(5, $this->value('[rating][stars]'));
        self::assertSame('Parfait', $this->value('[rating][comment]'));
        self::assertFalse($this->value('[ratable]'));
    }

    public function testCustomerManagesTokensFromAccount(): void
    {
        $this->logIn($this->customerUser());

        $crawler = $this->client->request('GET', '/mon-compte');
        $this->client->submit($crawler->selectButton('Créer un jeton')->form(['api_token[name]' => 'Mon application']));
        $crawler = $this->client->followRedirect();

        $plainToken = $crawler->filter('code.token')->text();
        self::assertStringStartsWith('vtc_', $plainToken);
        $this->client->request('GET', '/api/v1/moi', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$plainToken]);
        self::assertResponseIsSuccessful();

        $crawler = $this->client->request('GET', '/mon-compte');
        self::assertSelectorNotExists('code.token');
        $this->client->submit($crawler->selectButton('Révoquer')->form());
        $this->client->request('GET', '/api/v1/moi', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$plainToken]);
        self::assertResponseStatusCodeSame(401);
    }

    private function customerUser(bool $verified = true): User
    {
        $user = User::forCustomer($this->createCustomer());
        if ($verified) {
            $user->markEmailAsVerified(new \DateTimeImmutable());
        }
        $this->persistUser($user);

        return $user;
    }

    private function persistUser(User $user): void
    {
        $user->setPassword('!');
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    private function api(string $method, string $uri, User $user, ?array $payload = null): void
    {
        $token = static::getContainer()->get(ApiTokenIssuer::class)->issue($user, 'test');
        $server = ['HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_ACCEPT' => 'application/json'];

        if (null === $payload) {
            $this->client->request($method, $uri, server: $server);
        } else {
            $this->client->jsonRequest($method, $uri, $payload, $server);
        }
    }

    private function value(string $path): mixed
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return '' === $path ? $data : PropertyAccess::createPropertyAccessor()->getValue($data, $path);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Driver;
use App\Entity\Ride;
use App\Entity\Vehicle;
use App\Entity\VehicleCategory;

final class FleetTest extends AppWebTestCase
{
    public function testAdminAddsAVanAndGivesItToADriver(): void
    {
        $driver = $this->createDriver('AB-123-CD');
        $other = $this->createDriver('XY-999-ZZ');
        $this->logIn();

        $this->client->request('GET', '/admin/vehicules/nouveau');
        $this->client->submitForm('Enregistrer', [
            'vehicle[model]' => 'Mercedes Classe V',
            'vehicle[licensePlate]' => 'gd-404-gh',
            'vehicle[category]' => 'van',
        ]);
        self::assertResponseRedirects('/admin/vehicules', 303);
        $van = $this->findOne(Vehicle::class, ['licensePlate' => 'GD-404-GH']);

        $crawler = $this->client->request('GET', '/admin/chauffeurs/'.$driver->getId().'/modifier');
        $offered = $crawler->filter('#driver_vehicle option')->extract(['value']);
        self::assertContains((string) $van->getId(), $offered);
        self::assertContains((string) $driver->getVehicle()?->getId(), $offered);
        self::assertNotContains((string) $other->getVehicle()?->getId(), $offered);

        $this->client->submitForm('Enregistrer', ['driver[vehicle]' => (string) $van->getId()]);
        self::assertResponseRedirects();

        $this->entityManager()->clear();
        self::assertSame(VehicleCategory::Van, $this->findOne(Driver::class, ['id' => $driver->getId()])->getVehicle()?->getCategory());
        $this->client->request('GET', '/admin/vehicules');
        self::assertSelectorTextContains('table', 'Libre');
    }

    public function testVanBookingTakesSixPassengersAtTheVanRate(): void
    {
        $customer = $this->createCustomer();
        $this->logIn();

        $this->client->request('GET', '/admin/courses/nouvelle?client='.$customer->getId());
        $this->client->submitForm('Réserver', $this->booking(category: 'standard', passengers: 6));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Trop de passagers');

        $this->client->submitForm('Réserver', $this->booking(category: 'van', passengers: 6));
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--success', '34,58');
        $ride = $this->findOne(Ride::class);
        self::assertSame(VehicleCategory::Van, $ride->getVehicleCategory());
        self::assertSame(3458, $ride->getPrice()->cents);
    }

    public function testOnlyDriversOfTheBookedCategoryAreOffered(): void
    {
        $this->createDriver('AB-123-CD');
        $vanDriver = $this->createDriver('GD-404-GH', category: VehicleCategory::Van);
        $ride = $this->bookRide($this->createCustomer(), category: VehicleCategory::Van);
        $this->logIn();

        $crawler = $this->client->request('GET', '/admin/courses/'.$ride->getId());

        self::assertSame(['', (string) $vanDriver->getId()], $crawler->filter('#assign_driver_driver option')->extract(['value']));
        $this->client->submitForm('Affecter', ['assign_driver[driver]' => (string) $vanDriver->getId()]);
        $this->client->followRedirect();
        self::assertAnySelectorTextContains('.details dd', 'GD-404-GH');
    }

    public function testWorkflowRefusesAVehicleOfAnotherCategory(): void
    {
        $ride = $this->bookRide($this->createCustomer(), category: VehicleCategory::Business);

        $this->expectExceptionMessage('gamme « Berline affaires »');

        $this->workflow()->assign($ride, $this->createDriver());
    }

    public function testPriceEstimateDependsOnTheCategory(): void
    {
        $this->client->request('GET', '/api/estimation?distanceKm=12&category=business');

        self::assertResponseIsSuccessful();
        $estimate = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($estimate);
        self::assertSame(3724, $estimate['priceInCents']);
        self::assertSame('business', $estimate['category']);
    }

    /**
     * @return array<string, string>
     */
    private function booking(string $category, int $passengers): array
    {
        return [
            'ride_booking[pickupAddress]' => '3 place de la Bastille, Paris',
            'ride_booking[dropoffAddress]' => 'Montreuil',
            'ride_booking[pickupAt]' => new \DateTimeImmutable('+2 days')->format('Y-m-d\TH:i'),
            'ride_booking[distanceKm]' => '12',
            'ride_booking[vehicleCategory]' => $category,
            'ride_booking[passengers]' => (string) $passengers,
        ];
    }
}

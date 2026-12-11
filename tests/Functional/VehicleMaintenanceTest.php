<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\MaintenanceItem;
use App\Entity\MaintenanceType;
use App\Entity\Ride;
use App\Entity\RideStatus;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Fleet\VehicleMaintenance;

final class VehicleMaintenanceTest extends AppWebTestCase
{
    public function testAdminSchedulesThenCompletesAnOilChange(): void
    {
        $vehicle = $this->createDriver()->getVehicle() ?? self::fail();
        $this->logIn();

        $this->client->request('GET', '/admin/vehicules/'.$vehicle->getId());
        $this->client->submitForm('Planifier', [
            'maintenance_data[type]' => MaintenanceType::OilChange->value,
            'maintenance_data[dueKm]' => '60000',
        ]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Vidange planifié(e) à 60 000 km.');

        $this->client->submitForm('Fait', ['date' => new \DateTimeImmutable('-1 day')->format('Y-m-d'), 'kilometrage' => '59800', 'cout' => '189,90']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--success', 'Prochaine échéance le '.new \DateTimeImmutable('-1 day +12 months')->format('d/m/Y').' ou à 74 800 km.');
        self::assertSelectorTextContains('.details', '59 800 km');
        self::assertSelectorTextContains('body', '189,90');
        self::assertSame(2, $this->entityManager()->getRepository(MaintenanceItem::class)->count());
    }

    public function testSchedulingNeedsADueDateOrMileage(): void
    {
        $vehicle = $this->createDriver()->getVehicle() ?? self::fail();
        $this->logIn();

        $this->client->request('GET', '/admin/vehicules/'.$vehicle->getId());
        $this->client->submitForm('Planifier', ['maintenance_data[type]' => MaintenanceType::Tyres->value]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#entretiens', 'Indiquez une échéance');
    }

    public function testImmobilisedVehicleBlocksAssignmentAndListsTheRidesToReassign(): void
    {
        $driver = $this->createDriver();
        $customer = $this->createCustomer();
        $assigned = $this->bookRide($customer, 'tomorrow 10:00');
        $this->workflow()->assign($assigned, $driver);
        $other = $this->bookRide($customer, 'tomorrow 15:00');
        $vehicle = $driver->getVehicle() ?? self::fail();
        $this->logIn();

        $this->client->request('GET', '/admin/vehicules/'.$vehicle->getId());
        $this->client->submitForm('Immobiliser', ['motif' => 'Pare-brise fissuré']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash--success', 'Véhicule immobilisé : 1 course à réaffecter.');
        self::assertSelectorTextContains('.plain-list', $assigned->getReference());
        self::assertSelectorTextContains('.notice', 'véhicule immobilisé (Pare-brise fissuré)');

        $this->client->request('GET', '/admin/vehicules');
        self::assertSelectorTextContains('table', 'Immobilisé');

        $this->client->request('POST', '/admin/courses/'.$other->getId().'/affecter/'.$driver->getId(), ['_token' => 'csrf-token'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Véhicule indisponible à la date de la course : véhicule immobilisé (Pare-brise fissuré).');
        self::assertSame(RideStatus::Booked, $this->findOne(Ride::class, ['id' => $other->getId()])->getStatus());

        $this->client->request('GET', '/admin/vehicules/'.$vehicle->getId());
        $this->client->submitForm('Remettre en service');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Véhicule remis en service.');
        self::assertFalse($this->findOne(Vehicle::class)->isOutOfService());
    }

    public function testMaintenanceAlertIsEmailedOnce(): void
    {
        $driver = $this->createDriver();
        $vehicle = $driver->getVehicle() ?? self::fail();
        $vehicle->scheduleMaintenance(MaintenanceType::TechnicalInspection, new \DateTimeImmutable('+10 days'), null);
        $vehicle->scheduleMaintenance(MaintenanceType::Service, new \DateTimeImmutable('+6 months'), null);
        $this->entityManager()->flush();

        $maintenance = static::getContainer()->get(VehicleMaintenance::class);
        self::assertSame(1, $maintenance->sendDueAlerts());
        self::assertSame(0, $maintenance->sendDueAlerts());

        self::assertEmailCount(1);
        $email = self::sentEmail();
        self::assertEmailHeaderSame($email, 'subject', 'Toyota Prius+ AB-123-CD : contrôle technique à prévoir');
        self::assertEmailAddressContains($email, 'to', 'contact@vtc-manager.local');
        self::assertEmailAddressContains($email, 'cc', 'ab-123-cd@example.com');
        self::assertEmailHtmlBodyContains($email, 'ne peut plus être affecté');
    }

    public function testDriverRecordsTheMileageButCannotTurnItBack(): void
    {
        $driver = $this->createDriver();
        $this->logIn(User::forDriver($driver));

        $this->client->request('GET', '/chauffeur');
        $this->client->clickLink('Mon véhicule');
        $this->client->submitForm('Enregistrer', ['kilometrage' => '42150']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--success', 'Kilométrage enregistré');
        self::assertSelectorTextContains('.card', '42 150 km');

        $this->client->request('POST', '/chauffeur/vehicule/kilometrage', ['_token' => 'csrf-token', 'kilometrage' => '40000'], server: ['HTTP_ORIGIN' => 'http://localhost']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash--error', 'Le compteur ne peut pas reculer');
        self::assertSame(42150, $this->findOne(Vehicle::class)->getMileageKm());
    }
}

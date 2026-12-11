<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Booking\RideBooker;
use App\Booking\RideBooking;
use App\Booking\RideWorkflow;
use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\DriverDocument;
use App\Entity\DriverDocumentType;
use App\Entity\Ride;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Entity\VehicleCategory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;

abstract class AppWebTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        WebhookReceiver::reset();
        $this->entityManager()->getConnection()
            ->executeStatement('TRUNCATE tip, ride_expense, maintenance_item, audit_log, webhook_delivery, webhook_endpoint, api_token, driver_document, driver_unavailability, quote, payment, promo_code, driver_statement, ride_series, credit_note, invoice, ride, "user", customer, business_account, driver, vehicle RESTART IDENTITY CASCADE');
    }

    protected function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function logIn(?User $user = null): User
    {
        $user ??= new User('admin@test.local');
        $user->setPassword('unused');
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();
        $this->client->loginUser($user);

        return $user;
    }

    protected function createCustomer(string $email = 'claire@example.com'): Customer
    {
        $customer = new Customer();
        $customer->setFirstName('Claire');
        $customer->setLastName('Martin');
        $customer->setEmail($email);
        $customer->setPhone('06 12 34 56 78');
        $this->entityManager()->persist($customer);
        $this->entityManager()->flush();

        return $customer;
    }

    protected function createDriver(string $plate = 'AB-123-CD', bool $active = true, VehicleCategory $category = VehicleCategory::Standard): Driver
    {
        $vehicle = new Vehicle();
        $vehicle->setModel('Toyota Prius+');
        $vehicle->setLicensePlate($plate);
        $vehicle->setCategory($category);
        $this->entityManager()->persist($vehicle);

        $driver = new Driver();
        $driver->setFirstName('Nicolas');
        $driver->setLastName('Robert');
        $driver->setEmail(strtolower($plate).'@example.com');
        $driver->setPhone('06 11 22 33 44');
        $driver->setVtcCardNumber('VTC-'.$plate);
        $driver->setVehicle($vehicle);
        $driver->setActive($active);
        foreach (DriverDocumentType::cases() as $type) {
            new DriverDocument($driver, $type, new \DateTimeImmutable('+5 years'), null, new \DateTimeImmutable());
        }
        $this->entityManager()->persist($driver);
        $this->entityManager()->flush();

        return $driver;
    }

    protected function bookRide(Customer $customer, string $pickupAt = '+1 day', float $distanceKm = 12, VehicleCategory $category = VehicleCategory::Standard, bool $toAirport = false): Ride
    {
        $booking = new RideBooking();
        $booking->customer = $customer;
        $booking->pickupAddress = 'Gare de Lyon, Paris';
        $booking->dropoffAddress = 'Montreuil';
        $booking->pickupAt = new \DateTimeImmutable($pickupAt);
        $booking->distanceKm = $distanceKm;
        $booking->vehicleCategory = $category;
        $booking->toAirport = $toAirport;

        return static::getContainer()->get(RideBooker::class)->book($booking);
    }

    /**
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $criteria
     *
     * @return T
     */
    protected function findOne(string $class, array $criteria = []): object
    {
        $entity = $this->entityManager()->getRepository($class)->findOneBy($criteria);
        self::assertNotNull($entity, \sprintf('Aucun %s ne correspond.', $class));

        return $entity;
    }

    protected static function sentEmail(int $index = 0): Email
    {
        $email = self::getMailerMessage($index);
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }

    protected static function linkIn(Email $email): string
    {
        self::assertSame(1, preg_match('#href="(http[^"]+)"#', (string) $email->getHtmlBody(), $matches));

        return html_entity_decode($matches[1]);
    }

    protected function workflow(): RideWorkflow
    {
        return static::getContainer()->get(RideWorkflow::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Booking\RideBooker;
use App\Booking\RideBooking;
use App\Booking\RideWorkflow;
use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\Ride;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class AppWebTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager()->getConnection()
            ->executeStatement('TRUNCATE payment, invoice, ride, "user", customer, driver RESTART IDENTITY CASCADE');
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

    protected function createDriver(string $plate = 'AB-123-CD', bool $active = true): Driver
    {
        $driver = new Driver();
        $driver->setFirstName('Nicolas');
        $driver->setLastName('Robert');
        $driver->setEmail(strtolower($plate).'@example.com');
        $driver->setPhone('06 11 22 33 44');
        $driver->setVtcCardNumber('VTC-'.$plate);
        $driver->setVehicleModel('Toyota Prius+');
        $driver->setLicensePlate($plate);
        $driver->setActive($active);
        $this->entityManager()->persist($driver);
        $this->entityManager()->flush();

        return $driver;
    }

    protected function bookRide(Customer $customer, string $pickupAt = '+1 day', float $distanceKm = 12): Ride
    {
        $booking = new RideBooking();
        $booking->customer = $customer;
        $booking->pickupAddress = 'Gare de Lyon, Paris';
        $booking->dropoffAddress = 'Montreuil';
        $booking->pickupAt = new \DateTimeImmutable($pickupAt);
        $booking->distanceKm = $distanceKm;

        return static::getContainer()->get(RideBooker::class)->book($booking);
    }

    protected function workflow(): RideWorkflow
    {
        return static::getContainer()->get(RideWorkflow::class);
    }
}

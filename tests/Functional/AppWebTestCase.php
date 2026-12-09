<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Customer;
use App\Entity\Driver;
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
            ->executeStatement('TRUNCATE invoice, ride, customer, driver, "user" RESTART IDENTITY CASCADE');
    }

    protected function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function logIn(): User
    {
        $user = new User('admin@test.local');
        $user->setPassword('unused');
        $this->entityManager()->persist($user);
        $this->entityManager()->flush();
        $this->client->loginUser($user);

        return $user;
    }

    protected function createCustomer(): Customer
    {
        $customer = new Customer();
        $customer->setFirstName('Claire');
        $customer->setLastName('Martin');
        $customer->setEmail('claire@example.com');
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
}

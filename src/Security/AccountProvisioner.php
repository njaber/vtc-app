<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\User;
use App\Repository\CustomerRepository;
use App\Repository\UserRepository;
use App\Security\Event\CustomerRegistered;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class AccountProvisioner
{
    public function __construct(
        private UserRepository $users,
        private CustomerRepository $customers,
        private UserPasswordHasherInterface $hasher,
        private EntityManagerInterface $entityManager,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    public function createForDriver(Driver $driver, string $plainPassword): User
    {
        return $this->create(User::forDriver($driver), $plainPassword, verified: true);
    }

    public function createForCustomer(Customer $customer, string $plainPassword): User
    {
        return $this->create(User::forCustomer($customer), $plainPassword, verified: true);
    }

    public function register(Registration $registration): User
    {
        $email = mb_strtolower(trim((string) $registration->email));

        if (null !== $this->customers->findOneBy(['email' => $email])) {
            throw AccountAlreadyExists::customerFile();
        }

        $customer = new Customer();
        $customer->setFirstName($registration->firstName);
        $customer->setLastName($registration->lastName);
        $customer->setEmail($email);
        $customer->setPhone($registration->phone);
        $customer->setCompany($registration->company);
        $this->entityManager->persist($customer);

        $user = $this->create(User::forCustomer($customer), (string) $registration->plainPassword, verified: false);
        $this->eventDispatcher->dispatch(new CustomerRegistered($user));

        return $user;
    }

    public function changePassword(User $user, string $plainPassword): void
    {
        $user->setPassword($this->hasher->hashPassword($user, $plainPassword));
        $this->entityManager->flush();
    }

    public function verifyEmail(User $user): void
    {
        $user->markEmailAsVerified($this->clock->now());
        $this->entityManager->flush();
    }

    private function create(User $user, string $plainPassword, bool $verified): User
    {
        if ($this->users->emailIsTaken($user->getEmail())) {
            throw AccountAlreadyExists::forEmail($user->getEmail());
        }

        $user->setPassword($this->hasher->hashPassword($user, $plainPassword));
        if ($verified) {
            $user->markEmailAsVerified($this->clock->now());
        }
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}

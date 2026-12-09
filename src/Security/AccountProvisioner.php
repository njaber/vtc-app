<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Customer;
use App\Entity\Driver;
use App\Entity\User;
use App\Repository\CustomerRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class AccountProvisioner
{
    public function __construct(
        private UserRepository $users,
        private CustomerRepository $customers,
        private UserPasswordHasherInterface $hasher,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function createForDriver(Driver $driver, string $plainPassword): User
    {
        return $this->create(User::forDriver($driver), $plainPassword);
    }

    public function createForCustomer(Customer $customer, string $plainPassword): User
    {
        return $this->create(User::forCustomer($customer), $plainPassword);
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

        return $this->create(User::forCustomer($customer), (string) $registration->plainPassword);
    }

    private function create(User $user, string $plainPassword): User
    {
        if ($this->users->emailIsTaken($user->getEmail())) {
            throw AccountAlreadyExists::forEmail($user->getEmail());
        }

        $user->setPassword($this->hasher->hashPassword($user, $plainPassword));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}

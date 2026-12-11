<?php

declare(strict_types=1);

namespace App\Quoting;

use App\Entity\Customer;

final readonly class Prospect
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $email,
        public string $phone,
        public ?string $company = null,
    ) {
    }

    public static function fromCustomer(Customer $customer): self
    {
        return new self((string) $customer->getFirstName(), (string) $customer->getLastName(), (string) $customer->getEmail(), (string) $customer->getPhone(), $customer->getCompany());
    }

    public function fullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    public function toCustomer(): Customer
    {
        $customer = new Customer();
        $customer->setFirstName($this->firstName);
        $customer->setLastName($this->lastName);
        $customer->setEmail($this->email);
        $customer->setPhone($this->phone);
        $customer->setCompany($this->company);

        return $customer;
    }
}

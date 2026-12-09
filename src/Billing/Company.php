<?php

declare(strict_types=1);

namespace App\Billing;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class Company
{
    public function __construct(
        #[Autowire(env: 'APP_COMPANY_NAME')]
        public string $name,
        #[Autowire(env: 'APP_COMPANY_ADDRESS')]
        public string $address,
        #[Autowire(env: 'APP_COMPANY_SIRET')]
        public string $siret,
        #[Autowire(env: 'APP_COMPANY_VAT_NUMBER')]
        public string $vatNumber,
        #[Autowire(env: 'APP_COMPANY_EMAIL')]
        public string $email,
    ) {
    }
}

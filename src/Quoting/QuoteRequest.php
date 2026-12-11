<?php

declare(strict_types=1);

namespace App\Quoting;

use App\Booking\TripDetails;
use App\Entity\Customer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class QuoteRequest
{
    use TripDetails;

    public const string MINIMUM_NOTICE = '+3 hours';

    public ?Customer $customer = null;

    #[Assert\Length(max: 100)]
    public ?string $firstName = null;

    #[Assert\Length(max: 100)]
    public ?string $lastName = null;

    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\Regex('/^\+?[0-9 .()-]{6,30}$/', message: 'Numéro de téléphone invalide.')]
    public ?string $phone = null;

    #[Assert\Length(max: 255)]
    public ?string $company = null;

    #[Assert\Range(min: 1, max: 60)]
    public int $validityDays = 15;

    #[Assert\Callback]
    public function validateProspect(ExecutionContextInterface $context): void
    {
        if (null === $this->customer) {
            foreach (['firstName' => 'le prénom', 'lastName' => 'le nom', 'email' => 'l\'e-mail', 'phone' => 'le téléphone'] as $field => $label) {
                if (null === $this->{$field} || '' === trim($this->{$field})) {
                    $context->buildViolation(\sprintf('Choisissez un client ou indiquez %s du prospect.', $label))->atPath($field)->addViolation();
                }
            }
        }

        if (null !== $this->pickupAt && $this->pickupAt < new \DateTimeImmutable(self::MINIMUM_NOTICE)) {
            $context->buildViolation('Un devis doit laisser au moins 3 heures avant la prise en charge.')->atPath('pickupAt')->addViolation();
        }
    }

    public function prospect(): Prospect
    {
        return null === $this->customer
            ? new Prospect(trim((string) $this->firstName), trim((string) $this->lastName), trim((string) $this->email), trim((string) $this->phone), '' === trim((string) $this->company) ? null : trim((string) $this->company))
            : Prospect::fromCustomer($this->customer);
    }
}

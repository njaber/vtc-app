<?php

declare(strict_types=1);

namespace App\Billing;

use App\Entity\PaymentMethod;
use Symfony\Component\Validator\Constraints as Assert;

final class PaymentData
{
    #[Assert\NotNull]
    #[Assert\Positive(message: 'Le montant doit être positif.')]
    public ?int $amountCents = null;

    #[Assert\NotNull]
    public ?PaymentMethod $method = PaymentMethod::Card;

    #[Assert\NotNull]
    #[Assert\LessThanOrEqual('today', message: 'La date de paiement ne peut pas être dans le futur.')]
    public ?\DateTimeImmutable $paidAt = null;

    #[Assert\Length(max: 100)]
    public ?string $reference = null;
}

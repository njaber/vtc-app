<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\Customer;
use App\Entity\RideSeries;
use App\Promotion\UsablePromoCode;
use Symfony\Component\Validator\Constraints as Assert;

final class RideBooking
{
    use TripDetails;

    #[Assert\NotNull(message: 'Choisissez un client.')]
    public ?Customer $customer = null;

    #[UsablePromoCode]
    public ?string $promoCode = null;

    public ?RideSeries $series = null;
}

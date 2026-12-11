<?php

declare(strict_types=1);

namespace App\Billing\OnlinePayment;

enum CheckoutPurpose: string
{
    case Invoice = 'invoice_id';
    case Tip = 'tip_ride_id';
}

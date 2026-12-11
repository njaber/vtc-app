<?php

declare(strict_types=1);

namespace App\Billing\Event;

use App\Entity\RideExpense;

final readonly class RideExpenseDeclared
{
    public function __construct(
        public RideExpense $expense,
    ) {
    }
}

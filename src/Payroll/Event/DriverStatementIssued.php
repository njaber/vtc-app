<?php

declare(strict_types=1);

namespace App\Payroll\Event;

use App\Entity\DriverStatement;

final readonly class DriverStatementIssued
{
    public function __construct(
        public DriverStatement $statement,
    ) {
    }
}

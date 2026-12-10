<?php

declare(strict_types=1);

namespace App\Promotion;

use Symfony\Component\Validator\Constraint;

#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class UsablePromoCode extends Constraint
{
    public string $message = 'Ce code promo n\'existe pas ou n\'est plus valable.';
}

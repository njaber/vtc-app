<?php

declare(strict_types=1);

namespace App\Promotion;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class UsablePromoCodeValidator extends ConstraintValidator
{
    public function __construct(
        private readonly PromoCodes $promoCodes,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UsablePromoCode) {
            throw new UnexpectedTypeException($constraint, UsablePromoCode::class);
        }
        if (null === $value || '' === $value) {
            return;
        }
        if (!\is_string($value)) {
            throw new UnexpectedTypeException($value, 'string');
        }

        if (null === $this->promoCodes->findUsable($value)) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}

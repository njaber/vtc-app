<?php

declare(strict_types=1);

namespace App\Dispatch;

use Symfony\Component\Validator\Constraints as Assert;

final class UnavailabilityRequest
{
    #[Assert\NotNull(message: 'Indiquez le début.')]
    public ?\DateTimeImmutable $startsAt = null;

    #[Assert\NotNull(message: 'Indiquez la fin.')]
    #[Assert\GreaterThan(propertyPath: 'startsAt', message: 'La fin doit suivre le début.')]
    public ?\DateTimeImmutable $endsAt = null;

    #[Assert\Length(max: 255)]
    public ?string $reason = null;

    public static function wholeDay(\DateTimeImmutable $day): self
    {
        $request = new self();
        $request->startsAt = $day->setTime(0, 0);
        $request->endsAt = $request->startsAt->modify('+1 day');

        return $request;
    }
}

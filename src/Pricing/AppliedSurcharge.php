<?php

declare(strict_types=1);

namespace App\Pricing;

final readonly class AppliedSurcharge
{
    public function __construct(
        public TimeSurcharge $kind,
        public int $percent,
    ) {
        if ($percent <= 0) {
            throw new \InvalidArgumentException('Une majoration est positive.');
        }
    }

    public function label(): string
    {
        return \sprintf('%s (+%d %%)', $this->kind->label(), $this->percent);
    }
}

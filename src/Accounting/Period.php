<?php

declare(strict_types=1);

namespace App\Accounting;

final readonly class Period
{
    private function __construct(
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
    ) {
    }

    public static function between(\DateTimeImmutable $firstDay, \DateTimeImmutable $lastDay): self
    {
        $from = $firstDay->setTime(0, 0);
        $until = $lastDay->setTime(0, 0)->modify('+1 day');

        if ($until <= $from) {
            throw new \InvalidArgumentException('La date de fin doit suivre la date de début.');
        }

        return new self($from, $until);
    }

    public static function monthBefore(\DateTimeImmutable $day): self
    {
        $from = $day->modify('first day of previous month')->setTime(0, 0);

        return new self($from, $from->modify('+1 month'));
    }

    public function lastDay(): \DateTimeImmutable
    {
        return $this->until->modify('-1 day');
    }

    public function slug(): string
    {
        return $this->from->format('Y-m-d').'_'.$this->lastDay()->format('Y-m-d');
    }
}

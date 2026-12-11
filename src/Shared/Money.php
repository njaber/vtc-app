<?php

declare(strict_types=1);

namespace App\Shared;

final readonly class Money
{
    private function __construct(
        public int $cents,
    ) {
        if ($cents < 0) {
            throw new \InvalidArgumentException('Un montant ne peut pas être négatif.');
        }
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    public static function euros(float $amount): self
    {
        return new self((int) round($amount * 100));
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function add(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function subtract(self $other): self
    {
        return new self($this->cents - $other->cents);
    }

    public function multiply(int $factor): self
    {
        return new self($this->cents * $factor);
    }

    public function excludingVat(int $ratePercent): self
    {
        return new self((int) round($this->cents * 100 / (100 + $ratePercent)));
    }

    public function increasedBy(int $percent): self
    {
        return new self((int) round($this->cents * (100 + $percent) / 100));
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    public function format(): string
    {
        return number_format($this->cents / 100, 2, ',', "\u{202F}").' €';
    }

    public function __toString(): string
    {
        return $this->format();
    }
}

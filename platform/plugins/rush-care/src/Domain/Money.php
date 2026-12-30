<?php

namespace Botble\RushCare\Domain;

use InvalidArgumentException;

/** Integer Uganda shillings. No floats, no cents. */
final class Money
{
    private function __construct(public readonly int $ugx) {}

    public static function ugx(int $amount): self
    {
        return new self($amount);
    }

    public function plus(self $other): self
    {
        return new self($this->ugx + $other->ugx);
    }

    public function minus(self $other): self
    {
        return new self($this->ugx - $other->ugx);
    }

    public function times(int $quantity): self
    {
        if ($quantity !== 0 && abs($this->ugx) > intdiv(PHP_INT_MAX, abs($quantity))) {
            throw new InvalidArgumentException('Amount too large.');
        }

        return new self($this->ugx * $quantity);
    }

    /** "UGX 12,500", "-UGX 7,000". */
    public static function format(int $ugx): string
    {
        return ($ugx < 0 ? '-' : '').'UGX '.number_format(abs($ugx));
    }

    public function __toString(): string
    {
        return self::format($this->ugx);
    }
}

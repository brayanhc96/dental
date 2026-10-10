<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use JsonSerializable;
use Stringable;

/** Soles con 2 decimales, HALF_UP. Inmutable; nunca usa float. */
final class Money implements JsonSerializable, Stringable
{
    private function __construct(public readonly BigDecimal $amount) {}

    public static function of(self|BigNumber|int|string $value): self
    {
        return $value instanceof self ? $value : new self(BigDecimal::of($value)->toScale(2, RoundingMode::HalfUp));
    }

    public static function zero(): self
    {
        return self::of(0);
    }

    public function plus(self|BigNumber|int|string $other): self
    {
        return self::of($this->amount->plus(self::of($other)->amount));
    }

    public function minus(self|BigNumber|int|string $other): self
    {
        return self::of($this->amount->minus(self::of($other)->amount));
    }

    /** Multiplicador sin redondear antes (cantidad 0.5, tasa 0.18…); el resultado sí se redondea. */
    public function multipliedBy(BigNumber|int|string $factor): self
    {
        return self::of($this->amount->multipliedBy($factor));
    }

    public function dividedBy(BigNumber|int|string $divisor): self
    {
        return new self($this->amount->dividedBy($divisor, 2, RoundingMode::HalfUp));
    }

    public function isZero(): bool
    {
        return $this->amount->isZero();
    }

    public function isNegative(): bool
    {
        return $this->amount->isNegative();
    }

    public function compareTo(self|BigNumber|int|string $other): int
    {
        return $this->amount->compareTo(self::of($other)->amount);
    }

    public function __toString(): string
    {
        return (string) $this->amount;
    }

    public function jsonSerialize(): string
    {
        return (string) $this;
    }
}

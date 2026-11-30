<?php

declare(strict_types=1);

namespace App\Domain;

use InvalidArgumentException;
use JsonSerializable;
use OverflowException;

/** An exact amount in centavos (docs/adr/0004). Immutable, and never a float. */
final readonly class Money implements JsonSerializable
{
    private function __construct(public int $centavos) {}

    public static function centavos(int $centavos): self
    {
        return new self($centavos);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function plus(self $other): self
    {
        return self::exact($this->centavos + $other->centavos);
    }

    public function minus(self $other): self
    {
        return self::exact($this->centavos - $other->centavos);
    }

    public function times(int $quantity): self
    {
        return self::exact($this->centavos * $quantity);
    }

    public function equals(self $other): bool
    {
        return $this->centavos === $other->centavos;
    }

    public function greaterThan(self $other): bool
    {
        return $this->centavos > $other->centavos;
    }

    /** For example ₱1,234.50 or -₱0.05. Works on digits, so no amount loses precision. */
    public function format(): string
    {
        $digits = str_pad(ltrim((string) $this->centavos, '-'), 3, '0', STR_PAD_LEFT);
        $pesos = preg_replace('/\B(?=(\d{3})+$)/', ',', substr($digits, 0, -2));

        return ($this->centavos < 0 ? '-' : '').'₱'.$pesos.'.'.substr($digits, -2);
    }

    /** @return array{amount: int, formatted: string} */
    public function jsonSerialize(): array
    {
        return ['amount' => $this->centavos, 'formatted' => $this->format()];
    }

    /** A database value: an int, or the digit string some drivers return for BIGINT. */
    public static function fromDatabase(mixed $value): self
    {
        $int = is_int($value) ? $value : (is_string($value) ? filter_var($value, FILTER_VALIDATE_INT) : false);

        return is_int($int) ? new self($int) : throw new InvalidArgumentException('Not a whole number of centavos.');
    }

    /** PHP turns an overflowing integer into a float; money must fail instead. */
    private static function exact(int|float $centavos): self
    {
        return is_int($centavos) ? new self($centavos) : throw new OverflowException('Amount out of range.');
    }
}

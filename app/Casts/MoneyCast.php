<?php

namespace App\Casts;

use App\Support\Money;
use Brick\Math\BigNumber;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Columnas DECIMAL(12,2) ↔ Money. NULL se conserva (p. ej. "sin precio definido").
 *
 * @implements CastsAttributes<Money, Money|BigNumber|int|string>
 */
class MoneyCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        return $value === null ? null : Money::of((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : (string) Money::of($value);
    }
}

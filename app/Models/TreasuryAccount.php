<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\TreasuryAccountKind;
use App\Models\Concerns\BelongsToClinic;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Caja física o cuenta bancaria del consultorio. El saldo se calcula (TreasuryService::balances).
 *
 * @property TreasuryAccountKind $kind
 * @property Money $opening_balance
 * @property bool $is_active
 */
class TreasuryAccount extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => TreasuryAccountKind::class,
            'opening_balance' => MoneyCast::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<TreasuryEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(TreasuryEntry::class, 'account_id');
    }
}

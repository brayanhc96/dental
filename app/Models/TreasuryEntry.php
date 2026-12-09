<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\TreasuryEntryKind;
use App\Models\Concerns\BelongsToClinic;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Movimiento de tesorería. Solo se añade: no hay edición ni borrado individual.
 * Las dos patas de una transferencia comparten `group_id`.
 *
 * @property TreasuryEntryKind $kind
 * @property Money $amount
 * @property Carbon $at
 */
class TreasuryEntry extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => TreasuryEntryKind::class,
            'amount' => MoneyCast::class,
            'at' => 'datetime',
        ];
    }

    /** @return BelongsTo<TreasuryAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(TreasuryAccount::class, 'account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

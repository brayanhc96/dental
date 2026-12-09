<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToClinic;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Gasto (egreso) del consultorio. No se borra: se anula con motivo.
 *
 * @property ExpenseCategory $category
 * @property PaymentMethod $method
 * @property Money $amount
 * @property Carbon $expense_date
 * @property Carbon|null $voided_at
 * @property bool $is_recurring
 */
class Expense extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'category' => ExpenseCategory::class,
            'method' => PaymentMethod::class,
            'amount' => MoneyCast::class,
            'voided_at' => 'datetime',
            'is_recurring' => 'boolean',
        ];
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /** @param  Builder<Expense>  $query */
    public function scopeValid(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<User, $this> */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}

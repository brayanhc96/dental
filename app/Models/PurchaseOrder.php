<?php

namespace App\Models;

use App\Enums\PurchaseOrderStatus;
use App\Models\Concerns\BelongsToClinic;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Orden de compra a un proveedor (contacto de tipo «Proveedor»). No se borra: se cancela.
 *
 * @property int $id
 * @property int $supplier_id
 * @property PurchaseOrderStatus $status
 * @property Carbon|null $expected_date
 * @property string|null $notes
 * @property Carbon|null $received_at
 * @property Carbon|null $created_at
 * @property Contact $supplier
 */
class PurchaseOrder extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PurchaseOrderStatus::class,
            'expected_date' => 'date',
            'received_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Contact, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'supplier_id');
    }

    /** @return HasMany<PurchaseOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('id');
    }

    /** @return HasMany<PurchaseReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class)->orderByDesc('received_at')->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Total = Σ precio × cantidad pedida (líneas sin precio cuentan cero), como el PDF de la referencia. */
    public function total(): Money
    {
        return $this->lines->reduce(
            fn (Money $sum, PurchaseOrderLine $line): Money => $sum->plus($line->lineTotal()),
            Money::zero(),
        );
    }
}

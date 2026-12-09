<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Datos de compra de un contacto de tipo «Proveedor» (extensión 1:1: `suppliers.id` = `contacts.id`).
 * Nombre, teléfono, correo, dirección, notas y estado activo viven en el contacto.
 *
 * @property int $id
 * @property int|null $lead_time_days
 * @property bool $is_preferred
 * @property Contact $contact
 */
class Supplier extends Model
{
    use BelongsToClinic;

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = ['clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lead_time_days' => 'integer',
            'is_preferred' => 'boolean',
        ];
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'id');
    }

    /** @return HasMany<SupplierItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SupplierItem::class);
    }
}

<?php

namespace App\Models;

use App\Enums\ContactType;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Contacto externo (laboratorio, proveedor…). No se borra: se desactiva, para que las órdenes antiguas
 * sigan mostrando a qué laboratorio fueron.
 *
 * @property ContactType $contact_type
 * @property bool $is_active
 */
class Contact extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contact_type' => ContactType::class,
            'is_active' => 'boolean',
        ];
    }

    /** @param  Builder<Contact>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<Contact>  $query */
    public function scopeLabs(Builder $query): void
    {
        $query->where('contact_type', ContactType::Lab->value);
    }

    /** @return HasMany<LabOrder, $this> */
    public function labOrders(): HasMany
    {
        return $this->hasMany(LabOrder::class, 'lab_contact_id');
    }
}

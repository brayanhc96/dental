<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Avisos que acepta un paciente (réplica DentalPin `notification_preferences`).
 * Sin fila = acepta todo (opt-out, como la referencia).
 *
 * @property int $id
 * @property int $clinic_id
 * @property int $patient_id
 * @property bool $email_enabled
 * @property array<string, bool>|null $preferences
 */
class NotificationPreference extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    protected function casts(): array
    {
        return [
            'email_enabled' => 'boolean',
            'preferences' => 'array',
        ];
    }

    public function allows(string $type): bool
    {
        return (bool) (($this->preferences ?? [])[$type] ?? true);
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

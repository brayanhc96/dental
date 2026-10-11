<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Desafío de acceso al portal (M12B). El código nunca se guarda en claro: hash SHA-256 y, solo mientras la entrega
 * es asistida, el texto cifrado con la clave de la aplicación (se borra al verificar o vencer).
 *
 * @property int $id
 * @property int $clinic_id
 * @property int $patient_id
 * @property string $channel
 * @property string $destination_masked
 * @property string $code_hash
 * @property string|null $code_cipher
 * @property int $attempts
 * @property string $status
 * @property string $delivery_status
 * @property Carbon $expires_at
 */
class PatientLoginChallenge extends Model
{
    use BelongsToClinic;

    public const STATUS_PENDING = 'pending';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_LOCKED = 'locked';

    protected $fillable = [
        'patient_id', 'channel', 'destination_masked', 'code_hash', 'code_cipher',
        'attempts', 'status', 'delivery_status', 'expires_at', 'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

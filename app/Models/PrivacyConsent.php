<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Evento de consentimiento (réplica DentalPin `patient_consents`): append-only. Otorgar → retirar → otorgar
 * deja tres filas; la última por (paciente, finalidad) es el estado vigente. El texto mostrado al titular
 * se guarda literal (opcionalmente copiado de una plantilla de consentimiento).
 *
 * @property int $id
 * @property int $patient_id
 * @property string $purpose
 * @property bool $granted
 * @property ?string $provided_text
 * @property ?int $document_template_id
 * @property ?int $document_template_version
 * @property ?Carbon $granted_at
 * @property ?Carbon $withdrawn_at
 */
class PrivacyConsent extends Model
{
    use BelongsToClinic;

    /** Finalidades sugeridas por la referencia; se acepta también texto libre. */
    public const PURPOSES = [
        'sms' => 'Mensajes SMS',
        'email' => 'Correo electrónico',
        'third_party_sharing' => 'Compartir con terceros',
        'research' => 'Investigación',
    ];

    protected $guarded = ['id', 'clinic_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Los consentimientos no se modifican: registra un nuevo evento.'));
        static::deleting(fn () => throw new LogicException('Los consentimientos no se borran.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'granted' => 'boolean',
            'granted_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'patient_id' => 'integer',
            'document_template_id' => 'integer',
            'document_template_version' => 'integer',
        ];
    }

    public static function purposeLabel(string $purpose): string
    {
        return self::PURPOSES[$purpose] ?? $purpose;
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}

<?php

namespace App\Models;

use App\Enums\CommunicationStatus;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cola de salida y registro de cada correo automático (réplica DentalPin `communication_messages`).
 *
 * @property int $id
 * @property int $clinic_id
 * @property string $channel
 * @property string $to_address
 * @property int|null $patient_id
 * @property string $template_key
 * @property string|null $subject
 * @property string|null $body_text
 * @property CommunicationStatus $status
 * @property int $attempts
 * @property int $max_attempts
 * @property Carbon|null $next_attempt_at
 * @property string|null $error_message
 * @property string|null $dedup_key
 * @property Carbon|null $sent_at
 * @property string|null $triggered_by_event
 * @property array<string, mixed>|null $context_data
 * @property Carbon $created_at
 */
class CommunicationMessage extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => CommunicationStatus::class,
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'sent_at' => 'datetime',
            'context_data' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }
}

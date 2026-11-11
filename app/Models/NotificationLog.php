<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Bitácora de envíos automáticos. El cuerpo del mensaje no se guarda (puede contener datos de salud).
 *
 * @property int $id
 * @property int $clinic_id
 * @property int|null $patient_id
 * @property string $event
 * @property string $channel
 * @property string|null $recipient
 * @property string|null $subject
 * @property string $status
 * @property string|null $error
 * @property string|null $notifiable_type
 * @property int|null $notifiable_id
 * @property Carbon|null $sent_at
 */
class NotificationLog extends Model
{
    use BelongsToClinic;

    public const QUEUED = 'queued';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    protected $guarded = ['id', 'clinic_id'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

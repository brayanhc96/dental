<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Contacto de seguimiento registrado al hacer clic en WhatsApp (plantilla recall_notice_N).
 *
 * @property int $id
 * @property int $clinic_id
 * @property int $patient_id
 * @property int|null $user_id
 * @property string $channel
 * @property string $template_key
 * @property Carbon $contacted_at
 */
class ContactLog extends Model
{
    use BelongsToClinic;

    protected $fillable = ['patient_id', 'user_id', 'channel', 'template_key', 'contacted_at'];

    protected function casts(): array
    {
        return ['contacted_at' => 'datetime'];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}

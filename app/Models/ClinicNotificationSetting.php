<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;

/**
 * Qué avisos envía la clínica (réplica DentalPin `clinic_notification_settings`).
 *
 * @property int $id
 * @property int $clinic_id
 * @property array<string, array<string, mixed>>|null $settings
 */
class ClinicNotificationSetting extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }
}

<?php

namespace App\Models;

use App\Enums\DataBreachStatus;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Incidente de seguridad sobre datos personales (réplica DentalPin `data_breaches`).
 *
 * @property int $id
 * @property Carbon $occurred_at
 * @property string $description
 * @property list<string> $data_involved
 * @property ?int $affected_people
 * @property DataBreachStatus $status
 * @property ?Carbon $notified_authority_at
 * @property bool $reported
 */
class DataBreach extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'data_involved' => 'array',
            'affected_people' => 'integer',
            'status' => DataBreachStatus::class,
            'notified_authority_at' => 'datetime',
            'reported' => 'boolean',
        ];
    }
}

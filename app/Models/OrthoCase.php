<?php

namespace App\Models;

use App\Enums\OrthoApplianceType;
use App\Enums\OrthoCaseStatus;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Caso de ortodoncia de un paciente (réplica DentalPin `orthodontics`). Los arcos «en boca ahora» se derivan
 * de los controles; el próximo control se calcula desde el último control (OrthodonticsService).
 *
 * @property int $id
 * @property int $patient_id
 * @property ?int $professional_id
 * @property OrthoApplianceType $appliance_type
 * @property OrthoCaseStatus $status
 * @property Carbon $start_date
 * @property ?int $estimated_months
 * @property ?string $diagnosis_notes
 * @property ?string $current_upper_wire
 * @property ?string $current_lower_wire
 * @property ?Carbon $finished_at
 * @property ?Carbon $reopened_at
 * @property ?string $status_note
 * @property ?int $treatment_plan_id
 * @property ?int $plan_item_id
 */
class OrthoCase extends Model
{
    use BelongsToClinic;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'appliance_type' => OrthoApplianceType::class,
            'status' => OrthoCaseStatus::class,
            'start_date' => 'date',
            'estimated_months' => 'integer',
            'professional_id' => 'integer',
            'treatment_plan_id' => 'integer',
            'plan_item_id' => 'integer',
            'finished_at' => 'datetime',
            'reopened_at' => 'datetime',
            // Texto clínico cifrado (COMPARTIDO §4: campos sensibles con cast encrypted).
            'diagnosis_notes' => 'encrypted',
            'status_note' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<User, $this> */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'professional_id');
    }

    /** @return HasMany<OrthoControl, $this> */
    public function controls(): HasMany
    {
        return $this->hasMany(OrthoControl::class, 'case_id');
    }

    /** @return BelongsTo<TreatmentPlan, $this> */
    public function treatmentPlan(): BelongsTo
    {
        return $this->belongsTo(TreatmentPlan::class, 'treatment_plan_id');
    }

    /** @return BelongsTo<TreatmentPlanItem, $this> */
    public function planItem(): BelongsTo
    {
        return $this->belongsTo(TreatmentPlanItem::class, 'plan_item_id');
    }

    /**
     * Fotos del caso: archivos de la galería del paciente. Los archivados (soft delete) no aparecen.
     *
     * @return BelongsToMany<PatientFile, $this>
     */
    public function photos(): BelongsToMany
    {
        return $this->belongsToMany(PatientFile::class, 'ortho_case_photos', 'case_id', 'patient_file_id')
            ->withPivot('attached_by')
            ->withTimestamps();
    }
}

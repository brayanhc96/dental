<?php

namespace App\Models;

use App\Enums\LabImpressionType;
use App\Enums\LabOrderStatus;
use App\Enums\LabWorkType;
use App\Models\Concerns\BelongsToClinic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property LabOrderStatus $status
 * @property LabWorkType $work_type
 * @property LabImpressionType|null $impression_type
 */
class LabOrder extends Model
{
    use BelongsToClinic;
    use HasFactory;

    protected $guarded = ['id', 'clinic_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => LabOrderStatus::class,
            'work_type' => LabWorkType::class,
            'impression_type' => LabImpressionType::class,
            'sent_date' => 'date',
            'promised_date' => 'date',
            'received_date' => 'date',
            'installed_date' => 'date',
            'cost' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<ExternalContact, $this> */
    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(ExternalContact::class, 'external_contact_id');
    }

    /** @return BelongsTo<TreatmentPlan, $this> */
    public function treatmentPlan(): BelongsTo
    {
        return $this->belongsTo(TreatmentPlan::class);
    }

    /** @return BelongsTo<TreatmentPlanItem, $this> */
    public function treatmentPlanItem(): BelongsTo
    {
        return $this->belongsTo(TreatmentPlanItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<LabOrderAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(LabOrderAttachment::class);
    }

    public function isOverdue(): bool
    {
        if ($this->promised_date === null) {
            return false;
        }

        if (! in_array($this->status, LabOrderStatus::tracking(), true)) {
            return false;
        }

        return $this->promised_date->isBefore(today());
    }
}

<?php

namespace App\Models;

use App\Enums\IdentityDocumentType;
use App\Enums\PatientStatus;
use App\Enums\Sex;
use App\Models\Concerns\BelongsToClinic;
use App\Support\ClinicClock;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property IdentityDocumentType $document_type
 * @property Sex|null $sex
 * @property PatientStatus $status
 * @property Carbon|null $birth_date
 */
class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use BelongsToClinic, HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => IdentityDocumentType::class,
            'sex' => Sex::class,
            'birth_date' => 'date',
            'whatsapp_opt_in' => 'boolean',
            'do_not_contact' => 'boolean',
            'data_consent_at' => 'datetime',
            'portal_enabled' => 'boolean',
            'portal_last_login_at' => 'datetime',
            'portal_locked_until' => 'datetime',
            'status' => PatientStatus::class,
            'archived_at' => 'datetime',
            'last_visit_on' => 'date',
        ];
    }

    public function getFullNameAttribute(): string
    {
        $maternal = $this->maternal_surname ? ' '.$this->maternal_surname : '';

        return trim($this->paternal_surname.$maternal).', '.$this->first_names;
    }

    public function getShortNameAttribute(): string
    {
        if (filled($this->preferred_name)) {
            return (string) $this->preferred_name;
        }

        $parts = explode(' ', trim($this->first_names));
        $first = $parts[0];

        return trim($first.' '.$this->paternal_surname);
    }

    public function getAgeAttribute(): ?int
    {
        if ($this->birth_date === null) {
            return null;
        }

        return (int) $this->birth_date->diffInYears(ClinicClock::today());
    }

    public function getIsMinorAttribute(): bool
    {
        $age = $this->age;

        return $age !== null && $age < 18;
    }

    public function suggestedDentition(): string
    {
        $age = $this->age;

        if ($age === null) {
            return 'adult';
        }

        if ($age < 6) {
            return 'child';
        }

        if ($age < 13) {
            return 'mixed';
        }

        return 'adult';
    }

    /**
     * @return list<string>
     */
    public function medicalAlerts(): array
    {
        $history = $this->relationLoaded('medicalHistory')
            ? $this->medicalHistory
            : $this->medicalHistory()->first();

        if ($history === null) {
            return [];
        }

        $alerts = [];

        if ($history->has_allergies === true && filled($history->allergies)) {
            $alerts[] = 'Alergias: '.$history->allergies;
        } elseif ($history->has_allergies === true) {
            $alerts[] = 'Alergias';
        }

        if ($history->takes_anticoagulants === true) {
            $alerts[] = 'Anticoagulantes';
        }

        if ($history->is_pregnant === true) {
            $alerts[] = 'Embarazo';
        }

        foreach ($history->conditions ?? [] as $condition) {
            if ($condition === 'other' && filled($history->conditions_other)) {
                $alerts[] = (string) $history->conditions_other;

                continue;
            }

            $alerts[] = match ($condition) {
                'hypertension' => 'Hipertensión',
                'diabetes' => 'Diabetes',
                'cardiovascular' => 'Cardiovascular',
                'respiratory' => 'Respiratorio',
                'hepatitis' => 'Hepatitis',
                'hiv' => 'VIH',
                'anemia' => 'Anemia',
                'coagulation' => 'Coagulación',
                'epilepsy' => 'Epilepsia',
                'kidney' => 'Renal',
                'thyroid' => 'Tiroides',
                default => (string) $condition,
            };
        }

        return $alerts;
    }

    /**
     * @return HasOne<MedicalHistory, $this>
     */
    public function medicalHistory(): HasOne
    {
        return $this->hasOne(MedicalHistory::class);
    }

    /**
     * @return HasMany<PatientFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(PatientFile::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function primaryDentist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'primary_dentist_id');
    }

    /**
     * @return BelongsTo<PriceList, $this>
     */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }
}

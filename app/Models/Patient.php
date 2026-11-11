<?php

namespace App\Models;

use App\Enums\IdentityDocumentType;
use App\Enums\PatientStatus;
use App\Enums\Sex;
use App\Models\Concerns\BelongsToClinic;
use App\Support\ClinicClock;
use Database\Factories\PatientFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
 * @property Carbon|null $portal_locked_until
 */
class Patient extends Model implements AuthenticatableContract
{
    /** @use HasFactory<PatientFactory> */
    use Authenticatable, BelongsToClinic, HasFactory, SoftDeletes;

    protected $guarded = ['id', 'clinic_id'];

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
    /**
     * Banner de alertas para recepción y asistente (permiso clinical.alerts.view, Ley 29733: mínimo necesario).
     * Solo categorías de riesgo: nombre de alergias, anticoagulantes, embarazo y tres enfermedades de riesgo.
     * Nunca diagnósticos, condiciones de texto libre, notas ni historia clínica.
     *
     * @return list<string>
     */
    public function alertBanner(): array
    {
        $history = $this->relationLoaded('medicalHistory')
            ? $this->medicalHistory
            : $this->medicalHistory()->first();

        $alerts = $this->allergyBannerLines($history);

        if ($history?->takes_anticoagulants === true) {
            $alerts[] = 'Anticoagulantes';
        }

        if ($history?->is_pregnant === true) {
            $alerts[] = 'Embarazo';
        }

        $normalized = $this->loadedConditions();

        if ($normalized->isNotEmpty()) {
            foreach ($normalized as $condition) {
                $label = PatientCondition::BANNER[(string) $condition->catalog_key] ?? null;

                if ($label !== null) {
                    $alerts[] = $label;
                }
            }

            return $alerts;
        }

        foreach ($history?->conditions ?? [] as $condition) {
            $label = PatientCondition::BANNER[$condition] ?? null;

            if ($label !== null) {
                $alerts[] = $label;
            }
        }

        return $alerts;
    }

    /**
     * Alergias para cabecera, odontograma y receta: filas normalizadas; si no hay, texto heredado de la anamnesis.
     * Solo texto de riesgo (agente + severidad), sin reacción ni notas.
     *
     * @return list<string>
     */
    public function allergyAlerts(): array
    {
        $rows = $this->loadedAllergies();

        if ($rows->isNotEmpty()) {
            return $rows->map(fn (PatientAllergy $allergy): string => $allergy->alertLabel())->values()->all();
        }

        $history = $this->relationLoaded('medicalHistory') ? $this->medicalHistory : $this->medicalHistory()->first();

        return $history?->has_allergies === true && filled($history->allergies)
            ? [trim((string) $history->allergies)]
            : [];
    }

    /**
     * @return list<string>
     */
    private function allergyBannerLines(?MedicalHistory $history): array
    {
        $labels = $this->allergyAlerts();

        if ($labels !== []) {
            return array_map(fn (string $label): string => 'Alergia: '.$label, $labels);
        }

        return $history?->has_allergies === true ? ['Alergias'] : [];
    }

    /**
     * @return Collection<int, PatientAllergy>
     */
    private function loadedAllergies(): Collection
    {
        return $this->relationLoaded('allergies') ? $this->allergies : $this->allergies()->orderBy('id')->get();
    }

    /**
     * @return Collection<int, PatientCondition>
     */
    private function loadedConditions(): Collection
    {
        return $this->relationLoaded('conditions') ? $this->conditions : $this->conditions()->orderBy('id')->get();
    }

    /**
     * Alertas completas para quien tiene clinical.view; sin ese permiso devuelve solo el banner de riesgo.
     *
     * @return list<string>
     */
    public function medicalAlerts(?User $viewer = null): array
    {
        $viewer ??= auth()->user();
        $limited = $viewer instanceof User && ! $viewer->can('clinical.view');

        $history = $this->relationLoaded('medicalHistory')
            ? $this->medicalHistory
            : $this->medicalHistory()->first();

        if ($limited) {
            // Sin clinical.view solo el banner (clinical.alerts.view): nada de diagnósticos ni texto libre.
            return $this->alertBanner();
        }

        $alerts = [];
        $allergies = $this->allergyAlerts();

        if ($allergies !== []) {
            $alerts[] = 'Alergias: '.implode(', ', $allergies);
        } elseif ($history?->has_allergies === true) {
            $alerts[] = 'Alergias';
        }

        if ($history?->takes_anticoagulants === true) {
            $alerts[] = 'Anticoagulantes';
        }

        if ($history?->is_pregnant === true) {
            $alerts[] = 'Embarazo';
        }

        $normalized = $this->loadedConditions();

        if ($normalized->isNotEmpty()) {
            foreach ($normalized as $condition) {
                $alerts[] = (string) $condition->name;
            }

            return $alerts;
        }

        foreach ($history?->conditions ?? [] as $condition) {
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
     * @param  Builder<Patient>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $folded = mb_strtolower(strtr($term, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
        ]));
        $digits = preg_replace('/\D+/', '', $term) ?? '';

        $fold = static function (string $column): string {
            return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER({$column}),'á','a'),'é','e'),'í','i'),'ó','o'),'ú','u'),'ñ','n')";
        };

        $query->where(function (Builder $inner) use ($folded, $digits, $fold): void {
            foreach (['first_names', 'paternal_surname', 'maternal_surname', 'clinical_record_number', 'document_number'] as $column) {
                $inner->orWhereRaw($fold($column).' like ?', ['%'.$folded.'%']);
            }

            if ($digits === '') {
                return;
            }

            $phone = match (true) {
                str_starts_with($digits, '51') && strlen($digits) === 11 => '+'.$digits,
                strlen($digits) === 9 => '+51'.$digits,
                default => null,
            };

            if ($phone !== null) {
                $inner->orWhere('phone_e164', $phone);
            }
        });
    }

    /**
     * @return HasOne<MedicalHistory, $this>
     */
    public function medicalHistory(): HasOne
    {
        return $this->hasOne(MedicalHistory::class);
    }

    /**
     * @return HasMany<PatientAllergy, $this>
     */
    public function allergies(): HasMany
    {
        return $this->hasMany(PatientAllergy::class);
    }

    /**
     * @return HasMany<PatientMedication, $this>
     */
    public function medications(): HasMany
    {
        return $this->hasMany(PatientMedication::class);
    }

    /**
     * @return HasMany<PatientCondition, $this>
     */
    public function conditions(): HasMany
    {
        return $this->hasMany(PatientCondition::class);
    }

    /**
     * @return HasMany<PatientEmergencyContact, $this>
     */
    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(PatientEmergencyContact::class);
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

    /**
     * @return HasMany<Odontogram, $this>
     */
    public function odontograms(): HasMany
    {
        return $this->hasMany(Odontogram::class);
    }

    /**
     * @return HasMany<ClinicalNote, $this>
     */
    public function clinicalNotes(): HasMany
    {
        return $this->hasMany(ClinicalNote::class);
    }

    public function activeOdontogram(): ?Odontogram
    {
        return $this->odontograms()->where('active_marker', 1)->first();
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }
}

<?php

namespace App\Services;

use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientEmergencyContact;
use App\Models\PatientMedication;
use App\Models\PatientSurgicalHistory;
use App\Models\PatientSystemicDisease;
use App\Models\User;
use App\Support\PatientsClinical\ClinicalCatalog;
use App\Support\PatientsClinical\LegacyMedicalHistoryImporter;
use App\Support\PatientsClinical\LegacySync;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Anamnesis normalizada (réplica DentalPin `patients_clinical`): alergias, medicación, enfermedades
 * sistémicas, cirugías, contexto médico 1:1 y contacto de emergencia 1:1.
 *
 * - Nada se borra: «quitar» archiva (`status = archived`) y las listas solo muestran lo activo.
 * - Cada cambio se audita (sin el contenido clínico) y refresca el resumen de la anamnesis antigua
 *   (`LegacySync`) para que el banner de alertas y el aviso de recetas sigan al día.
 */
final class PatientClinicalService
{
    public const MEDICAL_READ = 'patients_clinical.medical.read';

    public const MEDICAL_WRITE = 'patients_clinical.medical.write';

    public const EMERGENCY_READ = 'patients_clinical.emergency.read';

    public const EMERGENCY_WRITE = 'patients_clinical.emergency.write';

    /** @var array<string, class-string<Model>> */
    public const ENTRIES = [
        'allergy' => PatientAllergy::class,
        'medication' => PatientMedication::class,
        'disease' => PatientSystemicDisease::class,
        'surgery' => PatientSurgicalHistory::class,
    ];

    private const ORIGINAL_TEXT_PREFIX = 'Texto original de la anamnesis: ';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LegacyMedicalHistoryImporter $importer,
        private readonly LegacySync $legacy,
    ) {}

    /** Copia la anamnesis antigua de este paciente si aún no se normalizó (p. ej. paciente creado después de la migración). */
    public function ensureNormalized(Patient $patient): void
    {
        $this->importer->importPatient($patient->id);
    }

    /**
     * @return array{allergies: Collection<int, PatientAllergy>, medications: Collection<int, PatientMedication>, diseases: Collection<int, PatientSystemicDisease>, surgeries: Collection<int, PatientSurgicalHistory>, context: MedicalHistory|null}
     */
    public function history(Patient $patient): array
    {
        $this->ensureNormalized($patient);

        return [
            'allergies' => PatientAllergy::query()->active()->where('patient_id', $patient->id)->orderBy('id')->get(),
            'medications' => PatientMedication::query()->active()->where('patient_id', $patient->id)->orderBy('id')->get(),
            'diseases' => PatientSystemicDisease::query()->active()->where('patient_id', $patient->id)->orderBy('id')->get(),
            'surgeries' => PatientSurgicalHistory::query()->active()->where('patient_id', $patient->id)->orderBy('id')->get(),
            'context' => MedicalHistory::query()->where('patient_id', $patient->id)->first(),
        ];
    }

    public function emergencyContact(Patient $patient): ?PatientEmergencyContact
    {
        return PatientEmergencyContact::query()->active()->where('patient_id', $patient->id)->first();
    }

    /**
     * Crea o edita una fila de una de las listas (alergia, medicación, enfermedad, cirugía).
     *
     * @param  array<string, mixed>  $input
     */
    public function saveEntry(Patient $patient, string $kind, array $input, ?int $id = null): Model
    {
        $this->ensureCan(self::MEDICAL_WRITE);
        $class = self::ENTRIES[$kind] ?? throw new \InvalidArgumentException("Tipo de antecedente desconocido: {$kind}");
        $data = $this->validate($this->clean($input), $this->entryRules($kind));

        if ($kind === 'disease') {
            $data['is_controlled'] = (bool) ($data['is_controlled'] ?? true);
            $data['is_critical'] = (bool) ($data['is_critical'] ?? false);
            // El código de la lista de condiciones (lo que lee el banner de recepción) solo se mantiene
            // mientras el nombre siga siendo el de esa condición; «otra» admite texto libre.
            $code = $data['legacy_code'] ?? null;
            if ($code !== null && $code !== ClinicalCatalog::LEGACY_OTHER
                && $data['name'] !== ClinicalCatalog::LEGACY_CONDITIONS[$code]['name']) {
                $data['legacy_code'] = null;
            }
        }

        if ($kind === 'allergy') {
            $data['severity'] ??= 'medium';
        }

        $this->ensureNormalized($patient);

        return DB::transaction(function () use ($patient, $kind, $class, $data, $id): Model {
            if ($id === null) {
                $row = new $class;
                $row->forceFill([
                    ...$data,
                    'clinic_id' => $patient->clinic_id,
                    'patient_id' => $patient->id,
                    'status' => ClinicalCatalog::STATUS_ACTIVE,
                    'created_by' => auth()->id(),
                ])->save();
                $action = 'created';
            } else {
                /** @var Model $row */
                $row = $class::query()->active()->where('patient_id', $patient->id)->lockForUpdate()->findOrFail($id);
                $data = $this->keepOriginalText($row, $data);
                $row->fill($data)->save();
                $action = 'updated';
            }

            $this->audit->log("patients_clinical.{$kind}.{$action}", $patient, [], ['id' => $row->getKey(), 'fields' => array_keys($data)]);
            $this->legacy->sync($patient->id);

            return $row;
        });
    }

    public function archiveEntry(Patient $patient, string $kind, int $id): void
    {
        $this->ensureCan(self::MEDICAL_WRITE);
        $class = self::ENTRIES[$kind] ?? throw new \InvalidArgumentException("Tipo de antecedente desconocido: {$kind}");

        DB::transaction(function () use ($patient, $kind, $class, $id): void {
            $row = $class::query()->active()->where('patient_id', $patient->id)->lockForUpdate()->findOrFail($id);
            $row->forceFill(['status' => ClinicalCatalog::STATUS_ARCHIVED])->save();

            $this->audit->log("patients_clinical.{$kind}.archived", $patient, [], ['id' => $id]);
            $this->legacy->sync($patient->id);
        });
    }

    /**
     * Contexto médico 1:1 (embarazo, anticoagulantes, hábitos, anestesia). Vive en `medical_histories`.
     *
     * @param  array<string, mixed>  $input
     */
    public function updateContext(Patient $patient, array $input): MedicalHistory
    {
        $this->ensureCan(self::MEDICAL_WRITE);
        $data = $this->validate($this->clean($input), [
            'is_pregnant' => ['nullable', 'boolean'],
            'pregnancy_week' => ['nullable', 'integer', 'between:1,42'],
            'is_lactating' => ['nullable', 'boolean'],
            'takes_anticoagulants' => ['nullable', 'boolean'],
            'anticoagulant_medication' => ['nullable', 'string', 'max:100'],
            'inr_value' => ['nullable', 'numeric', 'between:0,20'],
            'last_inr_date' => ['nullable', 'date', 'before_or_equal:today'],
            'smoker' => ['nullable', 'boolean'],
            'smoking_frequency' => ['nullable', 'string', 'max:100'],
            'alcohol_consumption' => ['nullable', Rule::in(array_keys(ClinicalCatalog::ALCOHOL))],
            'bruxism' => ['nullable', 'boolean'],
            'anesthesia_reaction' => ['nullable', 'boolean'],
            'anesthesia_reaction_details' => ['nullable', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($patient, $data): MedicalHistory {
            $history = MedicalHistory::query()->where('patient_id', $patient->id)->lockForUpdate()->first()
                ?? tap(new MedicalHistory)->forceFill([
                    'clinic_id' => $patient->clinic_id,
                    'patient_id' => $patient->id,
                    'conditions' => [],
                    'normalized_at' => now(),
                ]);

            // Casillas de tres estados: sí, no y «sin dato» (null). Solo cambian las que llegan;
            // un dato nunca preguntado no se convierte en «No».
            foreach (['is_pregnant', 'is_lactating', 'takes_anticoagulants', 'smoker', 'bruxism', 'anesthesia_reaction'] as $flag) {
                if (array_key_exists($flag, $data)) {
                    $data[$flag] = $data[$flag] === null ? null : (bool) $data[$flag];
                }
            }

            $isOn = fn (string $key): bool => (array_key_exists($key, $data) ? $data[$key] : $history->getAttribute($key)) === true;

            // Los detalles solo tienen sentido con su casilla marcada.
            if (! $isOn('is_pregnant')) {
                $data['pregnancy_week'] = null;
            }
            if (! $isOn('takes_anticoagulants')) {
                $data['anticoagulant_medication'] = $data['inr_value'] = $data['last_inr_date'] = null;
            }
            if (! $isOn('smoker')) {
                $data['smoking_frequency'] = null;
            }
            if (! $isOn('anesthesia_reaction')) {
                $data['anesthesia_reaction_details'] = null;
            }

            $history->forceFill([...$data, 'updated_by' => auth()->id()])->save();
            $this->audit->log('patients_clinical.context.updated', $patient, [], ['fields' => array_keys($data)]);

            return $history;
        });
    }

    /**
     * Contacto de emergencia 1:1: crea, edita o reactiva el archivado.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveEmergencyContact(Patient $patient, array $input): PatientEmergencyContact
    {
        $this->ensureCan(self::EMERGENCY_WRITE);
        $data = $this->validate($this->clean($input), [
            'name' => ['required', 'string', 'max:100'],
            'relationship' => ['nullable', Rule::in(array_keys(ClinicalCatalog::RELATIONSHIPS))],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ()\-]{6,20}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_legal_guardian' => ['boolean'],
        ], ['phone.regex' => 'Escribe un teléfono válido (solo números, espacios, guiones o +).']);
        $data['is_legal_guardian'] = (bool) ($data['is_legal_guardian'] ?? false);

        return DB::transaction(function () use ($patient, $data): PatientEmergencyContact {
            $contact = PatientEmergencyContact::query()->where('patient_id', $patient->id)->lockForUpdate()->first()
                ?? (new PatientEmergencyContact)->forceFill(['clinic_id' => $patient->clinic_id, 'patient_id' => $patient->id]);
            $action = $contact->exists ? 'updated' : 'created';

            $contact->forceFill([...$data, 'status' => ClinicalCatalog::STATUS_ACTIVE, 'updated_by' => auth()->id()])->save();
            $this->audit->log("patients_clinical.emergency_contact.{$action}", $patient, [], ['fields' => array_keys($data)]);

            return $contact;
        });
    }

    public function archiveEmergencyContact(Patient $patient): void
    {
        $this->ensureCan(self::EMERGENCY_WRITE);

        DB::transaction(function () use ($patient): void {
            $contact = PatientEmergencyContact::query()->active()->where('patient_id', $patient->id)->lockForUpdate()->firstOrFail();
            $contact->forceFill(['status' => ClinicalCatalog::STATUS_ARCHIVED, 'updated_by' => auth()->id()])->save();
            $this->audit->log('patients_clinical.emergency_contact.archived', $patient);
        });
    }

    /**
     * Alertas como DentalPin: alergias altas/críticas, embarazo, lactancia, anticoagulantes,
     * reacción a la anestesia y enfermedades marcadas como críticas.
     *
     * @param  array{allergies: Collection<int, PatientAllergy>, diseases: Collection<int, PatientSystemicDisease>, context: MedicalHistory|null}|null  $history
     * @return list<array{type: string, severity: string, title: string, details: string|null}>
     */
    public function alerts(Patient $patient, ?array $history = null): array
    {
        $history ??= $this->history($patient);
        $alerts = [];

        foreach ($history['allergies'] as $allergy) {
            if (in_array($allergy->severity, ['high', 'critical'], true)) {
                $alerts[] = ['type' => 'allergy', 'severity' => $allergy->severity, 'title' => 'Alergia: '.$allergy->name, 'details' => $allergy->reaction];
            }
        }

        $context = $history['context'];

        if ($context !== null) {
            if ($context->is_pregnant === true) {
                $week = $context->pregnancy_week;
                $alerts[] = ['type' => 'pregnancy', 'severity' => 'high', 'title' => 'Embarazada'.($week ? " ({$week} semanas)" : ''), 'details' => null];
            }
            if ($context->is_lactating === true) {
                $alerts[] = ['type' => 'lactating', 'severity' => 'medium', 'title' => 'En periodo de lactancia', 'details' => null];
            }
            if ($context->takes_anticoagulants === true) {
                $med = $context->anticoagulant_medication;
                $inr = $context->inr_value;
                $alerts[] = ['type' => 'anticoagulant', 'severity' => 'critical', 'title' => 'Anticoagulantes'.($med ? ": {$med}" : ''), 'details' => $inr !== null ? 'INR: '.$inr : null];
            }
            if ($context->anesthesia_reaction === true) {
                $alerts[] = ['type' => 'anesthesia_reaction', 'severity' => 'critical', 'title' => 'Reacción adversa a la anestesia', 'details' => $context->anesthesia_reaction_details];
            }
        }

        foreach ($history['diseases'] as $disease) {
            if ($disease->is_critical) {
                $alerts[] = ['type' => 'systemic_disease', 'severity' => 'high', 'title' => $disease->name, 'details' => $disease->notes];
            }
        }

        return $alerts;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function entryRules(string $kind): array
    {
        return match ($kind) {
            'allergy' => [
                'name' => ['required', 'string', 'max:100'],
                'type' => ['nullable', Rule::in(array_keys(ClinicalCatalog::ALLERGY_TYPES))],
                'severity' => ['nullable', Rule::in(array_keys(ClinicalCatalog::SEVERITIES))],
                'reaction' => ['nullable', 'string', 'max:500'],
                'notes' => ['nullable', 'string', 'max:2000'],
            ],
            'medication' => [
                'name' => ['required', 'string', 'max:100'],
                'dosage' => ['nullable', 'string', 'max:100'],
                'frequency' => ['nullable', 'string', 'max:100'],
                'start_date' => ['nullable', 'date', 'before_or_equal:today'],
                'notes' => ['nullable', 'string', 'max:2000'],
            ],
            'disease' => [
                'name' => ['required', 'string', 'max:100'],
                'type' => ['nullable', Rule::in(array_keys(ClinicalCatalog::DISEASE_TYPES))],
                'diagnosis_date' => ['nullable', 'date', 'before_or_equal:today'],
                'is_controlled' => ['boolean'],
                'is_critical' => ['boolean'],
                'medications' => ['nullable', 'string', 'max:2000'],
                'notes' => ['nullable', 'string', 'max:2000'],
                'legacy_code' => ['nullable', Rule::in([...array_keys(ClinicalCatalog::LEGACY_CONDITIONS), ClinicalCatalog::LEGACY_OTHER])],
            ],
            'surgery' => [
                'procedure' => ['required', 'string', 'max:200'],
                'surgery_date' => ['nullable', 'date', 'before_or_equal:today'],
                'complications' => ['nullable', 'string', 'max:2000'],
                'notes' => ['nullable', 'string', 'max:2000'],
            ],
            default => throw new \InvalidArgumentException("Tipo de antecedente desconocido: {$kind}"),
        };
    }

    /**
     * Si se renombra una fila copiada de la anamnesis cuyo texto largo quedó en notas, ese texto deja de
     * ser «el nombre completo» (el resumen usará el nombre nuevo) pero se conserva como referencia.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function keepOriginalText(Model $row, array $data): array
    {
        $stored = (string) ($row->getAttribute('notes') ?? '');
        $notes = array_key_exists('notes', $data) ? (string) ($data['notes'] ?? '') : $stored;
        $renamed = isset($data['name']) && $data['name'] !== $row->getAttribute('name');

        // Si cambia el nombre o se editan las notas, el texto copiado deja de ser «el nombre completo»
        // (así nada escrito en notas llega al banner), pero se conserva como referencia.
        if (str_starts_with($notes, LegacySync::FULL_TEXT_PREFIX) && ($renamed || $notes !== $stored)) {
            $data['notes'] = self::ORIGINAL_TEXT_PREFIX.mb_substr($notes, mb_strlen(LegacySync::FULL_TEXT_PREFIX));
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function clean(array $input): array
    {
        return array_map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value, $input);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, list<mixed>>  $rules
     * @param  array<string, string>  $messages
     * @return array<string, mixed>
     */
    private function validate(array $data, array $rules, array $messages = []): array
    {
        return Validator::make($data, $rules, $messages)->validate();
    }

    private function ensureCan(string $permission): void
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->can($permission)) {
            throw new AuthorizationException('No tienes permiso para modificar estos antecedentes.');
        }
    }
}

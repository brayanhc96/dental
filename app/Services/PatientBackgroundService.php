<?php

namespace App\Services;

use App\Enums\AllergySeverity;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\PatientEmergencyContact;
use App\Models\PatientMedication;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Antecedentes normalizados (alergias, medicación, condiciones, contactos de emergencia).
 * Escritura: clinical.edit (policy editClinical). Lectura: clinical.view. La auditoría guarda ids y tipo, nunca el contenido clínico.
 */
final class PatientBackgroundService
{
    public const TYPES = ['allergy', 'medication', 'condition', 'contact'];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Crea o actualiza una fila. Devuelve el modelo guardado.
     *
     * @param  array<string, mixed>  $input
     */
    public function save(Patient $patient, string $type, array $input, ?int $id = null): Model
    {
        Gate::authorize('editClinical', $patient);

        $data = $this->validated($type, $input);
        $class = $this->modelClass($type);
        $actorId = auth()->id();

        return DB::transaction(function () use ($patient, $type, $data, $class, $id, $actorId): Model {
            if ($id === null) {
                $row = $class::query()->create([
                    ...$data,
                    'patient_id' => $patient->id,
                    'clinic_id' => $patient->clinic_id,
                    'created_by' => $actorId,
                    'updated_by' => $actorId,
                ]);
            } else {
                $row = $class::query()->where('patient_id', $patient->id)->findOrFail($id);
                $row->update([...$data, 'updated_by' => $actorId]);
            }

            if ($type === 'contact' && ($data['is_primary'] ?? false)) {
                PatientEmergencyContact::query()
                    ->where('patient_id', $patient->id)
                    ->whereKeyNot($row->getKey())
                    ->update(['is_primary' => false]);
            }

            $this->audit->log($id === null ? "patient_background.{$type}_created" : "patient_background.{$type}_updated", $patient, [], [
                'row_id' => $row->getKey(),
            ]);

            return $row;
        });
    }

    public function remove(Patient $patient, string $type, int $id): void
    {
        Gate::authorize('editClinical', $patient);

        $row = $this->modelClass($type)::query()->where('patient_id', $patient->id)->findOrFail($id);
        $row->delete();

        $this->audit->log("patient_background.{$type}_removed", $patient, [], ['row_id' => $id]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validated(string $type, array $input): array
    {
        $rules = match ($type) {
            'allergy' => [
                'agent' => ['required', 'string', 'max:120'],
                'severity' => ['required', Rule::enum(AllergySeverity::class)],
                'reaction' => ['nullable', 'string', 'max:255'],
            ],
            'medication' => [
                'name' => ['required', 'string', 'max:255'],
                'dose' => ['nullable', 'string', 'max:80'],
                'frequency' => ['nullable', 'string', 'max:80'],
                'reason' => ['nullable', 'string', 'max:255'],
            ],
            'condition' => [
                'catalog_key' => ['nullable', Rule::in(array_keys(PatientCondition::CATALOG))],
                'name' => ['nullable', 'string', 'max:150'],
                'notes' => ['nullable', 'string', 'max:255'],
            ],
            'contact' => [
                'name' => ['required', 'string', 'max:150'],
                'relationship' => ['nullable', 'string', 'max:40'],
                'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ()\-]{6,20}$/'],
                'is_primary' => ['boolean'],
            ],
            default => throw ValidationException::withMessages(['type' => 'Tipo de antecedente no válido.']),
        };

        $messages = [
            'required' => 'Este campo es obligatorio.',
            'max' => 'Máximo :max caracteres.',
            'phone.regex' => 'Teléfono no válido (solo dígitos, espacios, + y guiones).',
            'catalog_key.in' => 'Condición no válida.',
            'severity.enum' => 'Severidad no válida.',
        ];

        $clean = Validator::make($input, $rules, $messages)->validate();

        foreach ($clean as $key => $value) {
            if (is_string($value)) {
                $clean[$key] = trim($value) === '' ? null : trim($value);
            }
        }

        if ($type === 'condition') {
            $key = $clean['catalog_key'] ?? null;
            $name = $clean['name'] ?? null;

            if ($key !== null && $name === null) {
                $clean['name'] = PatientCondition::CATALOG[$key];
            }

            if (($clean['name'] ?? null) === null) {
                throw ValidationException::withMessages(['name' => 'Elige una condición o escribe su nombre.']);
            }
        }

        if ($type === 'contact') {
            $clean['is_primary'] = (bool) ($clean['is_primary'] ?? false);
        }

        return $clean;
    }

    /**
     * @return class-string<Model>
     */
    private function modelClass(string $type): string
    {
        return match ($type) {
            'allergy' => PatientAllergy::class,
            'medication' => PatientMedication::class,
            'condition' => PatientCondition::class,
            'contact' => PatientEmergencyContact::class,
            default => throw ValidationException::withMessages(['type' => 'Tipo de antecedente no válido.']),
        };
    }
}

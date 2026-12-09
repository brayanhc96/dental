<?php

namespace App\Services;

use App\Enums\PatientRelationshipType;
use App\Exceptions\DomainRuleException;
use App\Models\Patient;
use App\Models\PatientRelationship;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Parentescos entre pacientes (réplica DentalPin `patient_relationships`).
 */
final class PatientRelationshipsService
{
    public const READ = 'patient_relationships.read';

    public const WRITE = 'patient_relationships.write';

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Patient $patient, array $data): PatientRelationship
    {
        $valid = Validator::make($data, [
            'related_patient_id' => ['required', 'integer', 'different:patient_id'],
            'relationship_type' => ['required', Rule::enum(PatientRelationshipType::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'related_patient_id.required' => 'Elige un paciente para vincular.',
            'relationship_type.required' => 'Elige el tipo de vínculo.',
        ])->validate();

        $relatedId = (int) $valid['related_patient_id'];

        if ($relatedId === $patient->id) {
            throw new DomainRuleException('Un paciente no puede vincularse consigo mismo.', 'related_patient_id', 'relationship_self');
        }

        if (! Patient::query()->whereKey($relatedId)->exists()) {
            throw ValidationException::withMessages([
                'related_patient_id' => 'El paciente vinculado no pertenece a esta clínica.',
            ]);
        }

        if ($this->pairExists($patient->id, $relatedId)) {
            throw new DomainRuleException('Estos dos pacientes ya están vinculados.', 'related_patient_id', 'relationship_duplicate');
        }

        try {
            return PatientRelationship::query()->create([
                'patient_id' => $patient->id,
                'related_patient_id' => $relatedId,
                'relationship_type' => $valid['relationship_type'],
                'notes' => $valid['notes'] ?? null,
            ]);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'patient_relationships_pair_unique')) {
                throw new DomainRuleException('Estos dos pacientes ya están vinculados.', 'related_patient_id', 'relationship_duplicate');
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PatientRelationship $relationship, array $data): PatientRelationship
    {
        $valid = Validator::make($data, [
            'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        $relationship->fill($valid);
        $relationship->save();

        return $relationship->fresh();
    }

    public function delete(PatientRelationship $relationship): void
    {
        $relationship->delete();
    }

    /**
     * Filas visibles desde la ficha del paciente (etiqueta ya invertida si aplica).
     *
     * @return list<array{id: int, patient_id: int, related_patient_id: int, related_patient_name: string, relationship_type: string, relationship_label: string, notes: string|null, created_at: CarbonInterface|null}>
     */
    public function listForPatient(Patient $patient): array
    {
        $rows = PatientRelationship::query()
            ->where(fn ($q) => $q->where('patient_id', $patient->id)->orWhere('related_patient_id', $patient->id))
            ->orderByDesc('id')
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $otherIds = $rows->map(fn (PatientRelationship $r) => $r->patient_id === $patient->id
            ? $r->related_patient_id
            : $r->patient_id)->unique()->values();

        $names = Patient::query()->whereIn('id', $otherIds)->get()->keyBy('id');

        $out = [];
        foreach ($rows as $row) {
            $subjectIsPatient = $row->patient_id === $patient->id;
            $otherId = $subjectIsPatient ? $row->related_patient_id : $row->patient_id;
            $type = $row->relationship_type;
            $label = $subjectIsPatient
                ? $type->label()
                : $type->inverse()->label();

            $out[] = [
                'id' => $row->id,
                'patient_id' => $patient->id,
                'related_patient_id' => $otherId,
                'related_patient_name' => $names->get($otherId)->full_name ?? '—',
                'relationship_type' => $type->value,
                'relationship_label' => $label,
                'notes' => $row->notes,
                'created_at' => $row->created_at,
            ];
        }

        return $out;
    }

    public function findForPatient(Patient $patient, int $relationshipId): ?PatientRelationship
    {
        return PatientRelationship::query()
            ->whereKey($relationshipId)
            ->where(fn ($q) => $q->where('patient_id', $patient->id)->orWhere('related_patient_id', $patient->id))
            ->first();
    }

    private function pairExists(int $a, int $b): bool
    {
        return PatientRelationship::query()
            ->where(fn ($q) => $q
                ->where(fn ($q2) => $q2->where('patient_id', $a)->where('related_patient_id', $b))
                ->orWhere(fn ($q2) => $q2->where('patient_id', $b)->where('related_patient_id', $a)))
            ->exists();
    }
}

<?php

namespace App\Services;

use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientMedication;
use App\Models\PatientSurgicalHistory;
use App\Models\PatientSystemicDisease;
use App\Models\ReferenceAllergy;
use App\Models\ReferenceContraindication;
use App\Models\ReferenceDisease;
use App\Models\ReferenceInteraction;
use App\Models\ReferenceMedication;
use App\Models\ReferenceSurgery;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Referencias médicas (réplica DentalPin `medical_reference`). Todo filtrado por clínica (scope global).
 * Desactivar es suave: lo ya enlazado en fichas sigue existiendo, solo deja de salir en búsquedas.
 * Las alertas por paciente solo cruzan entradas con `reference_id` (nada de coincidencias por nombre).
 */
final class MedicalReferenceService
{
    public const READ = 'medical_reference.read';

    public const WRITE = 'medical_reference.write';

    /** @var array<string, class-string<Model>> */
    public const LISTS = [
        'allergy' => ReferenceAllergy::class,
        'medication' => ReferenceMedication::class,
        'disease' => ReferenceDisease::class,
        'surgery' => ReferenceSurgery::class,
    ];

    /** Anamnesis que puede enlazarse a cada lista. @var array<string, class-string<Model>> */
    public const PATIENT_ENTRIES = [
        'allergy' => PatientAllergy::class,
        'medication' => PatientMedication::class,
        'disease' => PatientSystemicDisease::class,
        'surgery' => PatientSurgicalHistory::class,
    ];

    /**
     * @return Collection<int, Model>
     */
    public function search(string $list, ?string $query = null, bool $activeOnly = true, int $limit = 25): Collection
    {
        $model = $this->model($list);
        $term = mb_strtolower(trim((string) $query));

        return $model::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->when($term !== '', fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', ['%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%']))
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    public function create(string $list, string $name): Model
    {
        $model = $this->model($list);
        $name = $this->validName($name);
        $this->assertNameFree($model, $name);

        return $model::query()->create(['name' => $name, 'is_active' => true]);
    }

    public function rename(string $list, int $id, string $name): Model
    {
        $model = $this->model($list);
        $row = $model::query()->findOrFail($id);
        $name = $this->validName($name);
        $this->assertNameFree($model, $name, $row->getKey());
        $row->forceFill(['name' => $name])->save();

        return $row;
    }

    public function setActive(string $list, int $id, bool $active): Model
    {
        $row = $this->model($list)::query()->findOrFail($id);
        $row->forceFill(['is_active' => $active])->save();

        return $row;
    }

    public function createInteraction(int $medicationA, int $medicationB, string $riskNote): ReferenceInteraction
    {
        if ($medicationA === $medicationB) {
            throw ValidationException::withMessages(['medication_b_id' => 'Un medicamento no puede interactuar consigo mismo.']);
        }
        $this->assertExists(ReferenceMedication::class, $medicationA, 'medication_a_id');
        $this->assertExists(ReferenceMedication::class, $medicationB, 'medication_b_id');

        // Orden canónico: (A,B) y (B,A) son siempre la misma fila.
        [$a, $b] = $medicationA < $medicationB ? [$medicationA, $medicationB] : [$medicationB, $medicationA];

        if (ReferenceInteraction::query()->where('medication_a_id', $a)->where('medication_b_id', $b)->exists()) {
            throw ValidationException::withMessages(['medication_b_id' => 'Este par de medicamentos ya está registrado.']);
        }

        return ReferenceInteraction::query()->create([
            'medication_a_id' => $a,
            'medication_b_id' => $b,
            'risk_note' => $this->validNote($riskNote),
            'is_active' => true,
        ]);
    }

    public function createContraindication(int $diseaseId, int $medicationId, string $riskNote): ReferenceContraindication
    {
        $this->assertExists(ReferenceDisease::class, $diseaseId, 'disease_id');
        $this->assertExists(ReferenceMedication::class, $medicationId, 'medication_id');

        if (ReferenceContraindication::query()->where('disease_id', $diseaseId)->where('medication_id', $medicationId)->exists()) {
            throw ValidationException::withMessages(['medication_id' => 'Esta combinación ya está registrada.']);
        }

        return ReferenceContraindication::query()->create([
            'disease_id' => $diseaseId,
            'medication_id' => $medicationId,
            'risk_note' => $this->validNote($riskNote),
            'is_active' => true,
        ]);
    }

    /** Cambia la nota de riesgo o desactiva un par. $kind: interaction | contraindication. */
    public function updatePair(string $kind, int $id, ?string $riskNote = null, ?bool $active = null): Model
    {
        $model = match ($kind) {
            'interaction' => ReferenceInteraction::class,
            'contraindication' => ReferenceContraindication::class,
            default => abort(404),
        };
        $row = $model::query()->findOrFail($id);
        if ($riskNote !== null) {
            $row->setAttribute('risk_note', $this->validNote($riskNote));
        }
        if ($active !== null) {
            $row->setAttribute('is_active', $active);
        }
        $row->save();

        return $row;
    }

    /**
     * Enlaza (o desenlaza con null) una entrada de la anamnesis con un ítem de la lista. Solo escribe reference_id.
     */
    public function linkPatientEntry(Patient $patient, string $list, int $entryId, ?int $referenceId): Model
    {
        $entryModel = self::PATIENT_ENTRIES[$list] ?? abort(404);
        $entry = $entryModel::query()->where('patient_id', $patient->id)->findOrFail($entryId);

        if ($referenceId !== null) {
            $this->assertExists($this->model($list), $referenceId, 'reference_id', activeOnly: true);
        }

        $entry->forceFill(['reference_id' => $referenceId])->save();

        return $entry;
    }

    /**
     * Alertas activas del paciente: interacciones entre sus medicamentos activos enlazados y
     * contraindicaciones entre sus enfermedades activas enlazadas y esos medicamentos.
     *
     * @return list<array{type: 'interaction'|'contraindication', risk_note: string, involved: array{0: string, 1: string}}>
     */
    public function patientFlags(Patient $patient): array
    {
        $medIds = PatientMedication::query()->where('patient_id', $patient->id)->where('status', 'active')
            ->whereNotNull('reference_id')->pluck('reference_id')->map(fn ($v) => (int) $v)->unique()->all();
        $diseaseIds = PatientSystemicDisease::query()->where('patient_id', $patient->id)->where('status', 'active')
            ->whereNotNull('reference_id')->pluck('reference_id')->map(fn ($v) => (int) $v)->unique()->all();

        $flags = [];

        if (count($medIds) >= 2) {
            ReferenceInteraction::query()->with(['medicationA', 'medicationB'])->where('is_active', true)
                ->whereIn('medication_a_id', $medIds)->whereIn('medication_b_id', $medIds)
                ->orderBy('id')->get()
                ->each(function (ReferenceInteraction $it) use (&$flags): void {
                    $flags[] = ['type' => 'interaction', 'risk_note' => $it->risk_note, 'involved' => [(string) $it->medicationA?->name, (string) $it->medicationB?->name]];
                });
        }

        if ($medIds !== [] && $diseaseIds !== []) {
            ReferenceContraindication::query()->with(['disease', 'medication'])->where('is_active', true)
                ->whereIn('disease_id', $diseaseIds)->whereIn('medication_id', $medIds)
                ->orderBy('id')->get()
                ->each(function (ReferenceContraindication $c) use (&$flags): void {
                    $flags[] = ['type' => 'contraindication', 'risk_note' => $c->risk_note, 'involved' => [(string) $c->disease?->name, (string) $c->medication?->name]];
                });
        }

        return $flags;
    }

    /**
     * @return class-string<Model>
     */
    private function model(string $list): string
    {
        return self::LISTS[$list] ?? abort(404);
    }

    private function validName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 150) {
            throw ValidationException::withMessages(['name' => 'Escribe un nombre de hasta 150 caracteres.']);
        }

        return $name;
    }

    private function validNote(string $note): string
    {
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 2000) {
            throw ValidationException::withMessages(['risk_note' => 'Describe el riesgo (hasta 2000 caracteres).']);
        }

        return $note;
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function assertNameFree(string $model, string $name, mixed $exceptId = null): void
    {
        $taken = $model::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => '«'.$name.'» ya existe en esta lista.']);
        }
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function assertExists(string $model, int $id, string $field, bool $activeOnly = false): void
    {
        $exists = $model::query()->whereKey($id)->when($activeOnly, fn ($q) => $q->where('is_active', true))->exists();
        if (! $exists) {
            throw ValidationException::withMessages([$field => 'Elige un elemento de la lista de esta clínica.']);
        }
    }
}

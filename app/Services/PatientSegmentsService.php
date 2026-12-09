<?php

namespace App\Services;

use App\Exceptions\DomainRuleException;
use App\Models\Patient;
use App\Models\PatientSegment;
use App\Models\PatientSegmentLink;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Etiquetas de paciente para campañas (réplica DentalPin `patient_segments`).
 */
final class PatientSegmentsService
{
    public const READ = 'patient_segments.read';

    public const WRITE = 'patient_segments.write';

    /**
     * @return Collection<int, PatientSegment>
     */
    public function listWithMemberCounts(): Collection
    {
        return PatientSegment::query()
            ->withCount('links')
            ->orderBy('name')
            ->get()
            ->each(function (PatientSegment $segment): void {
                $segment->setAttribute('member_count', (int) $segment->links_count);
            });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): PatientSegment
    {
        $valid = $this->validateSegment($data, creating: true);

        try {
            return PatientSegment::query()->create($valid);
        } catch (QueryException $e) {
            if ($this->isDuplicateName($e)) {
                throw new DomainRuleException('Ya existe un grupo con ese nombre.', 'name', 'segment_duplicate_name');
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PatientSegment $segment, array $data): PatientSegment
    {
        $valid = $this->validateSegment($data, creating: false);

        try {
            $segment->fill($valid);
            $segment->save();

            return $segment->fresh();
        } catch (QueryException $e) {
            if ($this->isDuplicateName($e)) {
                throw new DomainRuleException('Ya existe un grupo con ese nombre.', 'name', 'segment_duplicate_name');
            }

            throw $e;
        }
    }

    public function delete(PatientSegment $segment): void
    {
        $segment->delete();
    }

    public function assign(PatientSegment $segment, Patient $patient): PatientSegmentLink
    {
        $this->assertPatientInClinic($patient);

        try {
            return PatientSegmentLink::query()->create([
                'segment_id' => $segment->id,
                'patient_id' => $patient->id,
            ]);
        } catch (QueryException $e) {
            if ($this->isDuplicateLink($e)) {
                throw new DomainRuleException('El paciente ya pertenece a este grupo.', 'patient_id', 'segment_already_member');
            }

            throw $e;
        }
    }

    public function unassign(PatientSegment $segment, Patient $patient): void
    {
        $link = PatientSegmentLink::query()
            ->where('segment_id', $segment->id)
            ->where('patient_id', $patient->id)
            ->first();

        if ($link === null) {
            throw new DomainRuleException('El paciente no está en este grupo.', 'patient_id', 'segment_not_member');
        }

        $link->delete();
    }

    /**
     * @return Collection<int, Patient>
     */
    public function members(PatientSegment $segment): Collection
    {
        return Patient::query()
            ->whereIn('id', PatientSegmentLink::query()->where('segment_id', $segment->id)->select('patient_id'))
            ->orderBy('paternal_surname')
            ->orderBy('first_names')
            ->get();
    }

    /**
     * @return Collection<int, PatientSegment>
     */
    public function forPatient(Patient $patient): Collection
    {
        return PatientSegment::query()
            ->whereIn('id', PatientSegmentLink::query()->where('patient_id', $patient->id)->select('segment_id'))
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validateSegment(array $data, bool $creating): array
    {
        $rules = [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'min:1', 'max:60'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];

        return Validator::make($data, $rules, [
            'name.required' => 'Escribe el nombre del grupo.',
            'name.max' => 'El nombre no puede pasar de 60 caracteres.',
            'color.regex' => 'El color debe ser un hex válido (#RRGGBB).',
        ])->validate();
    }

    private function assertPatientInClinic(Patient $patient): void
    {
        if (! Patient::query()->whereKey($patient->id)->exists()) {
            throw ValidationException::withMessages(['patient_id' => 'Paciente no encontrado.']);
        }
    }

    private function isDuplicateName(QueryException $e): bool
    {
        return str_contains($e->getMessage(), 'patient_segments_clinic_name_unique');
    }

    private function isDuplicateLink(QueryException $e): bool
    {
        return str_contains($e->getMessage(), 'patient_segment_links_pair_unique');
    }
}

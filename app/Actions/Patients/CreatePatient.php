<?php

namespace App\Actions\Patients;

use App\Enums\IdentityDocumentType;
use App\Enums\PatientStatus;
use App\Models\MedicalHistory;
use App\Models\Patient;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SequenceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreatePatient
{
    public function __construct(
        private readonly SequenceService $sequences,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $history
     */
    public function execute(array $attributes, array $history = [], ?User $actor = null): Patient
    {
        $actor ??= auth()->user() instanceof User ? auth()->user() : null;
        $clinicId = (int) ($attributes['clinic_id'] ?? $actor?->getAttribute('clinic_id'));

        if ($clinicId <= 0) {
            throw ValidationException::withMessages([
                'clinic_id' => 'No se pudo determinar la clínica del paciente.',
            ]);
        }

        $attributes = $this->normalize($attributes);
        $this->assertUniqueDocument($clinicId, $attributes);

        return DB::transaction(function () use ($attributes, $history, $actor, $clinicId): Patient {
            $number = $this->sequences->clinicalRecord(
                $this->sequences->next('clinical_record', $clinicId)
            );

            $patient = Patient::query()->create([
                ...$attributes,
                'clinic_id' => $clinicId,
                'clinical_record_number' => $number,
                'status' => $attributes['status'] ?? PatientStatus::Active,
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]);

            MedicalHistory::query()->create([
                'clinic_id' => $clinicId,
                'patient_id' => $patient->id,
                'conditions' => [],
                'updated_by' => $actor?->id,
                ...$history,
            ]);

            $this->audit->log('patients.created', $patient, [], [
                'clinical_record_number' => $patient->clinical_record_number,
                'document_number' => $patient->document_number,
            ]);

            return $patient->fresh(['medicalHistory']) ?? $patient;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalize(array $attributes): array
    {
        if (isset($attributes['document_number']) && is_string($attributes['document_number'])) {
            $attributes['document_number'] = strtoupper(preg_replace('/\s+/', '', $attributes['document_number']) ?? '');
        }

        if (($attributes['document_type'] ?? null) === IdentityDocumentType::None->value
            || ($attributes['document_type'] ?? null) === IdentityDocumentType::None) {
            $attributes['document_number'] = null;
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function assertUniqueDocument(int $clinicId, array $attributes): void
    {
        $type = $attributes['document_type'] ?? null;
        $number = $attributes['document_number'] ?? null;

        if ($number === null || $number === '') {
            return;
        }

        $typeValue = $type instanceof IdentityDocumentType ? $type->value : (string) $type;

        if ($typeValue === IdentityDocumentType::None->value) {
            return;
        }

        $existing = Patient::query()
            ->where('clinic_id', $clinicId)
            ->where('document_type', $typeValue)
            ->where('document_number', $number)
            ->first();

        if ($existing === null) {
            return;
        }

        throw ValidationException::withMessages([
            'document_number' => "Ya existe un paciente con este documento: {$existing->full_name} ({$existing->clinical_record_number}).",
        ]);
    }
}

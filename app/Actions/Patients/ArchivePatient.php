<?php

namespace App\Actions\Patients;

use App\Enums\PatientStatus;
use App\Jobs\FlagRecallsOnPatientArchived;
use App\Models\Patient;
use App\Models\User;
use App\Services\AuditLogger;

final class ArchivePatient
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function execute(Patient $patient, ?User $actor = null): Patient
    {
        $actor ??= auth()->user() instanceof User ? auth()->user() : null;
        $before = ['status' => $patient->status->value];

        $patient->forceFill([
            'status' => PatientStatus::Archived,
            'archived_at' => now(),
            'updated_by' => $actor?->id,
        ])->save();

        $this->audit->log('patients.archived', $patient, $before, [
            'status' => PatientStatus::Archived->value,
        ]);

        FlagRecallsOnPatientArchived::dispatch((int) $patient->clinic_id, (int) $patient->id);

        return $patient->refresh();
    }
}

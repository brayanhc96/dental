<?php

namespace App\Services;

use App\Enums\PrescriptionStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use App\Policies\PrescriptionPolicy;
use App\Support\ClinicClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PrescriptionService
{
    public function __construct(
        private readonly SequenceService $sequences,
        private readonly AuditLogger $audit,
    ) {}

    public function createDraft(
        Patient $patient,
        User $dentist,
        ?int $appointmentId = null,
        ?int $clinicalNoteId = null,
    ): Prescription {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        abort_unless(app(PrescriptionPolicy::class)->create($actor, $patient), 403);

        $year = ClinicClock::now()->year;
        $clinicId = (int) $patient->clinic_id;

        return DB::transaction(function () use ($patient, $dentist, $appointmentId, $clinicalNoteId, $year, $clinicId): Prescription {
            $n = $this->sequences->next('prescription_'.$year, $clinicId);

            $prescription = Prescription::query()->create([
                'clinic_id' => $clinicId,
                'number' => $this->sequences->yearly('RX', $year, $n),
                'patient_id' => $patient->id,
                'dentist_id' => $dentist->id,
                'appointment_id' => $appointmentId,
                'clinical_note_id' => $clinicalNoteId,
                'status' => PrescriptionStatus::Draft,
            ]);

            $this->audit->log('prescriptions.draft_created', $prescription, ['patient_id' => $patient->id]);

            return $prescription->load('items');
        });
    }

    /**
     * @param  list<array{medication_catalog_id?: int|null, drug_name: string, presentation?: string|null, dose: string, frequency: string, duration?: string|null, quantity?: string|null, instructions?: string|null}>  $lines
     */
    public function syncDraftItems(Prescription $prescription, array $lines, ?string $notes = null): Prescription
    {
        Gate::authorize('update', $prescription);
        $this->guardDraft($prescription);

        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'Agrega al menos un medicamento.']);
        }

        return DB::transaction(function () use ($prescription, $lines, $notes): Prescription {
            $prescription->items()->delete();

            foreach (array_values($lines) as $index => $line) {
                $name = trim($line['drug_name'] ?? '');
                $dose = trim($line['dose'] ?? '');
                $frequency = trim($line['frequency'] ?? '');

                if ($name === '' || $dose === '' || $frequency === '') {
                    throw ValidationException::withMessages(['items' => 'Cada medicamento necesita nombre, dosis y frecuencia.']);
                }

                PrescriptionItem::query()->create([
                    'clinic_id' => $prescription->clinic_id,
                    'prescription_id' => $prescription->id,
                    'medication_catalog_id' => $line['medication_catalog_id'] ?? null,
                    'drug_name' => mb_substr($name, 0, 150),
                    'presentation' => filled($line['presentation'] ?? null)
                        ? mb_substr((string) $line['presentation'], 0, 100)
                        : null,
                    'dose' => mb_substr($dose, 0, 100),
                    'frequency' => mb_substr($frequency, 0, 100),
                    'duration' => filled($line['duration'] ?? null)
                        ? mb_substr((string) $line['duration'], 0, 60)
                        : null,
                    'quantity' => filled($line['quantity'] ?? null)
                        ? mb_substr((string) $line['quantity'], 0, 30)
                        : null,
                    'instructions' => filled($line['instructions'] ?? null)
                        ? (string) $line['instructions']
                        : null,
                    'sort_order' => $index,
                ]);
            }

            if ($notes !== null) {
                $prescription->forceFill(['notes' => trim($notes) !== '' ? trim($notes) : null])->save();
            }

            $this->audit->log('prescriptions.draft_saved', $prescription->fresh());

            return $prescription->fresh(['items']);
        });
    }

    public function issue(Prescription $prescription, User $professional): Prescription
    {
        Gate::authorize('issue', $prescription);
        $this->guardDraft($prescription);

        $prescription->loadMissing('items');
        if ($prescription->items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'No puedes emitir una receta sin medicamentos.']);
        }

        return DB::transaction(function () use ($prescription, $professional): Prescription {
            $snapshot = [
                'name' => trim(($professional->title_prefix ? $professional->title_prefix.' ' : '').$professional->name),
                'cop' => $professional->cop_number,
                'rne' => $professional->rne_number,
            ];

            $prescription->forceFill([
                'status' => PrescriptionStatus::Issued,
                'issued_on' => ClinicClock::today(),
                'prescriber_snapshot' => $snapshot,
            ])->save();

            $this->audit->log('prescriptions.issued', $prescription->fresh());

            return $prescription->fresh(['items', 'patient', 'dentist']);
        });
    }

    public function void(Prescription $prescription, User $actor, string $reason): Prescription
    {
        Gate::authorize('void', $prescription);
        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['void_reason' => 'Indica el motivo de anulación (máximo 500 caracteres).']);
        }

        return DB::transaction(function () use ($prescription, $actor, $reason): Prescription {
            $prescription->forceFill([
                'status' => PrescriptionStatus::Voided,
                'voided_at' => now(),
                'voided_by' => $actor->id,
                'void_reason' => $reason,
            ])->save();

            $this->audit->log('prescriptions.voided', $prescription->fresh(), ['reason' => $reason]);

            return $prescription->fresh(['items']);
        });
    }

    private function guardDraft(Prescription $prescription): void
    {
        if ($prescription->status !== PrescriptionStatus::Draft) {
            throw new DomainRuleException('Solo se puede editar un borrador de receta.');
        }
    }
}

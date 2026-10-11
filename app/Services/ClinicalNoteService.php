<?php

namespace App\Services;

use App\Enums\ClinicalNoteKind;
use App\Enums\Dentition;
use App\Enums\DiagnosisType;
use App\Exceptions\DomainRuleException;
use App\Models\ClinicalNote;
use App\Models\ClinicalNoteDiagnosis;
use App\Models\Icd10Code;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ClinicalNoteService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function view(Patient $patient): void
    {
        Gate::authorize('viewClinical', $patient);
        $this->audit->log('clinical_record.viewed', $patient);
    }

    /**
     * @param  list<int>|null  $teeth
     */
    public function write(
        Patient $patient,
        ClinicalNoteKind $kind,
        string $body,
        ?int $appointmentId = null,
        ?array $teeth = null,
        ?ClinicalNote $addendumOf = null,
    ): ClinicalNote {
        Gate::authorize('create', ClinicalNote::class);

        $text = trim($body);

        if ($text === '' || mb_strlen($text) > 10000) {
            throw ValidationException::withMessages(['body' => 'Escribe la nota (hasta 10 000 caracteres).']);
        }

        $this->assertTeeth($teeth);

        if ($addendumOf !== null && $addendumOf->patient_id !== $patient->id) {
            throw ValidationException::withMessages(['addendum_of_id' => 'La adenda es de otro paciente.']);
        }

        return DB::transaction(function () use ($patient, $kind, $text, $appointmentId, $teeth, $addendumOf): ClinicalNote {
            $note = ClinicalNote::query()->create([
                'patient_id' => $patient->id,
                'appointment_id' => $appointmentId,
                'author_id' => $this->actor()->id,
                'kind' => $kind,
                'body' => $text,
                'teeth' => $teeth,
                'addendum_of_id' => $addendumOf?->id,
            ]);

            $this->audit->log('clinical_notes.created', $note, [], [
                'patient_id' => $patient->id,
                'kind' => $kind->value,
            ]);

            return $note;
        });
    }

    /**
     * @param  list<int>|null  $teeth
     */
    public function diagnose(ClinicalNote $note, string $code, DiagnosisType $type, ?array $teeth = null): ClinicalNoteDiagnosis
    {
        Gate::authorize('update', $note);
        $this->assertTeeth($teeth);

        $icd = Icd10Code::query()->whereKey(strtoupper(trim($code)))->first();

        if ($icd === null || ! $icd->is_active) {
            throw ValidationException::withMessages(['icd10_code' => 'Ese código CIE-10 no está en el catálogo.']);
        }

        return DB::transaction(function () use ($note, $icd, $type, $teeth): ClinicalNoteDiagnosis {
            $diagnosis = ClinicalNoteDiagnosis::query()->create([
                'clinical_note_id' => $note->id,
                'patient_id' => $note->patient_id,
                'icd10_code' => $icd->code,
                'type' => $type,
                'teeth' => $teeth,
                'created_by' => $this->actor()->id,
            ]);

            $this->audit->log('clinical_notes.diagnosed', $note, [], ['icd10_code' => $icd->code]);

            return $diagnosis;
        });
    }

    public function sign(ClinicalNote $note): ClinicalNote
    {
        Gate::authorize('sign', $note);

        if ($note->signed_at !== null) {
            throw new DomainRuleException('Esta nota ya está firmada.', 'signed_at');
        }

        $note->forceFill([
            'signed_at' => now(),
            'signed_by' => $this->actor()->id,
        ])->save();
        $this->audit->log('clinical_notes.signed', $note);

        return $note;
    }

    public function discard(ClinicalNote $note): void
    {
        Gate::authorize('delete', $note);

        if ($note->signed_at !== null) {
            throw new DomainRuleException('Una nota firmada no se borra. Agrega una adenda.', 'signed_at');
        }

        $note->delete();
        $this->audit->log('clinical_notes.discarded', $note);
    }

    /**
     * @param  list<int>|null  $teeth
     */
    private function assertTeeth(?array $teeth): void
    {
        if ($teeth === null) {
            return;
        }

        foreach ($teeth as $tooth) {
            if (! Dentition::Mixed->accepts($tooth)) {
                throw ValidationException::withMessages(['teeth' => 'Hay una pieza que no es FDI.']);
            }
        }
    }

    private function actor(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
